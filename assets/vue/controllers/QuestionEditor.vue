<template>
    <div class="editor" :class="{ 'has-list': listInline, 'has-preview': previewInline }">
        <div ref="bar" class="editor__bar">
            <h1 ref="title" tabindex="-1">Questions</h1>
            <div class="editor__state">
                <p role="status">
                    <span class="badge" :class="{ 'badge--ok': save.state === 'saved' && !outdated, 'badge--warn': save.state === 'error' || outdated }">
                        <svg v-if="save.state === 'saved' && !outdated" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5 9-10" fill="none" stroke="currentColor" stroke-width="3" /></svg>
                        {{ outdated && save.state === 'saved' ? 'Version dépassée' : SAVE_LABELS[save.state] }}
                    </span>
                </p>
                <span class="note">{{ questionCount }} question{{ questionCount > 1 ? 's' : '' }}, {{ pointsLabel(totalPoints(items)) }}</span>
                <button v-if="incomplete.length" type="button" class="editor__todo" @click="pick(incomplete[0])">{{ incomplete.length }} à compléter</button>
            </div>
            <div class="editor__tools">
                <button ref="listButton" type="button" class="btn" :aria-expanded="String(listInline || listDialogOpen)" @click="toggleList"><span>Liste<span class="editor__long"> des questions</span></span></button>
                <button ref="previewButton" type="button" class="btn" :aria-expanded="String(previewInline || previewDialogOpen)" @click="togglePreview"><span>Aperçu<span class="editor__long"> de la copie</span></span></button>
                <MenuButton :items="menu" aria-label="Autres actions : texte, LaTeX, import et export" />
            </div>
            <div v-if="save.state === 'error'" class="editor__error">
                <p role="alert">{{ save.error }}</p>
                <template v-if="save.code === 'stale'">
                    <a class="btn btn--sm" :href="pageUrl" target="_blank" rel="noopener">Voir la version enregistrée<span class="sr-only"> (nouvel onglet)</span></a>
                    <button type="button" class="btn btn--sm" @click="discardChanges">Abandonner mes modifications</button>
                    <button type="button" class="btn btn--sm" @click="keepMine">Remplacer par ma version</button>
                </template>
                <button v-else-if="save.code === 'regrade'" type="button" class="btn btn--sm btn--primary" @click="confirmRegrade">Recalculer les notes et enregistrer</button>
                <button v-else-if="save.code === 'locked'" type="button" class="btn btn--sm" @click="discardChanges">Revenir au sujet enregistré</button>
                <button v-else type="button" class="btn btn--sm" @click="autosave.flush()">Réessayer</button>
            </div>
            <!-- Même sujet dans un autre onglet : la zone reste en place pour que son texte soit annoncé -->
            <div class="editor__tabs" :class="{ 'is-empty': !tabNotice }">
                <p role="status">{{ tabNotice }}</p>
                <button v-if="tabNotice && outdated" type="button" class="btn btn--sm" @click="reload">Charger la dernière version</button>
                <button v-else-if="tabNotice" type="button" class="btn btn--sm btn--ghost" @click="dismissTabs">Fermer ce message</button>
            </div>
        </div>

        <nav v-if="listInline" class="editor__list" aria-label="Liste des questions">
            <div class="editor__side-head">
                <h2>Liste des questions</h2>
                <button type="button" class="btn btn--sm btn--ghost" @click="hideList">Masquer<span class="sr-only">{{ ' ' }}la liste des questions</span></button>
            </div>
            <SubjectList :items="items" :selected="selected" :problems="problems" @pick="pick" />
        </nav>

        <div class="editor__main">
            <!-- Tout le sujet en texte ou en LaTeX -->
            <template v-if="mode !== 'form'">
                <div class="editor__source-head">
                    <h2 id="source-title">{{ mode === 'text' ? 'Tout le sujet en texte' : 'Tout le sujet en LaTeX' }}</h2>
                    <button type="button" class="btn" @click="showForm">Revenir au formulaire</button>
                </div>
                <template v-if="mode === 'text'">
                    <textarea ref="sourceField" v-model="source" class="code" spellcheck="false" aria-labelledby="source-title" aria-describedby="source-hint" @input="onTextInput"></textarea>
                    <p id="source-hint" class="hint">
                        <code>## Titre</code> ouvre une section. <code>&gt;&gt;&gt; Titre</code> ouvre un texte commun, suivi du texte puis de ses questions, fermé par <code>&lt;&lt;&lt;</code>.
                        <code># Énoncé {2 pts}</code> ouvre une question, <code>+</code> bonne réponse, <code>-</code> mauvaise.
                        Entre accolades : <code>multiple</code>, ou <code>rédigée, 6 lignes</code> pour une réponse écrite. Formules entre <code>$…$</code>, code entre accents graves ou entre deux lignes <code>```</code>.
                    </p>
                    <div class="note" role="status">
                        <template v-if="textStatus">{{ textStatus }}</template>
                        <ul v-if="textIssues.length" class="issues"><li v-for="issue in textIssues" :key="issue">{{ issue }}</li></ul>
                    </div>
                </template>
                <template v-else>
                    <textarea ref="sourceField" class="code" spellcheck="false" readonly aria-labelledby="source-title" aria-describedby="source-hint" :value="latex"></textarea>
                    <p id="source-hint" class="hint">
                        Environnements compatibles Auto Multiple Choice (<code>question</code>, <code>questionmult</code>, <code>choices</code>).
                        Ce mode est pour l'instant en lecture seule : il sert à reprendre le sujet dans Auto Multiple Choice. La saisie en LaTeX arrive dans une prochaine version.
                    </p>
                </template>
            </template>

            <!-- Le sujet, de haut en bas ; l'élément choisi s'ouvre sur place -->
            <template v-else>
                <p v-if="!items.length" class="empty">Le sujet est vide. Ajoutez une question, un texte commun ou une section.</p>
                <ol v-else class="blocks" aria-label="Sujet">
                    <li v-for="(item, i) in items" :key="keyOf(item)" :ref="(el) => setRow(i, el)" class="block" :class="[`block--${item.k}`, { 'is-grouped': item.k === 'q' && item.g }]">
                        <SubjectBlockForm v-if="i === selected" :ref="setOpenForm" :index="i" :render="render" @add="add" @close="close(i)" @moved="onMoved" @remove="remove" @undoable="offerUndo" />
                        <SubjectBlock v-else :items="items" :index="i" :problem="problems[i]" :render="render" @open="pick(i)">
                            <template #edit><button type="button" class="btn btn--sm btn--ghost block-read__edit" @click="pick(i)">Modifier<span class="sr-only">{{ ` ${nameOf(i)}` }}</span></button></template>
                        </SubjectBlock>
                    </li>
                </ol>
                <div class="editor__add" role="group" aria-label="Ajouter à la fin du sujet">
                    <span class="note">Ajouter à la fin</span>
                    <button v-for="kind in KINDS" :key="kind.id" type="button" class="btn" @click="addAtEnd(kind.id)">+ {{ kind.label }}</button>
                </div>
            </template>
        </div>

        <aside v-if="previewInline" class="editor__preview" aria-labelledby="preview-title">
            <div class="editor__side-head">
                <h2 id="preview-title">Aperçu de la copie</h2>
                <button type="button" class="btn btn--sm btn--ghost" @click="hidePreview">Masquer<span class="sr-only">{{ ' ' }}l'aperçu de la copie</span></button>
            </div>
            <p class="hint">Dans l'ordre du sujet ; sur les copies, questions et réponses sont mélangées si vous l'avez choisi.</p>
            <!-- Région défilante, atteignable au clavier -->
            <div ref="previewScroll" class="editor__preview-scroll" tabindex="0" role="region" aria-labelledby="preview-title">
                <PaperPreview :items="items" :exam-title="examTitle" v-bind="paper" :selected="selected" :image-base="imagesUrl" interactive />
            </div>
        </aside>

        <!-- Sans la place à côté du sujet : panneaux par-dessus la page -->
        <dialog ref="listDialog" class="sheet sheet--side" aria-labelledby="list-dialog-title" @close="listDialogOpen = false" @click.self="listDialog.close()">
            <div class="editor__side-head">
                <h2 id="list-dialog-title">Liste des questions</h2>
                <button type="button" class="btn btn--sm" @click="listDialog.close()">Fermer</button>
            </div>
            <SubjectList v-if="listDialogOpen" :items="items" :selected="selected" :problems="problems" @pick="pickFromDialog" />
        </dialog>
        <dialog ref="previewDialog" class="sheet" aria-labelledby="preview-dialog-title" @close="previewDialogOpen = false" @click.self="previewDialog.close()">
            <div class="editor__side-head">
                <h2 id="preview-dialog-title">Aperçu de la copie</h2>
                <button type="button" class="btn btn--sm" @click="previewDialog.close()">Fermer</button>
            </div>
            <PaperPreview v-if="previewDialogOpen" :items="items" :exam-title="examTitle" v-bind="paper" :selected="selected" :image-base="imagesUrl" interactive />
        </dialog>

        <!-- Annuler : pas de délai, le message reste jusqu'à ce qu'on le ferme ou qu'une autre action le remplace -->
        <div v-if="undo" class="undo" role="group" aria-label="Dernière action">
            <span>{{ undo.label }}</span>
            <button ref="undoButton" type="button" class="undo__action" @click="runUndo">Annuler</button>
            <button type="button" aria-label="Fermer ce message" @click="dismissUndo">✕</button>
        </div>
        <p class="sr-only" role="status">{{ editor.state.announcement }}</p>
    </div>
</template>

<script setup>
/*
 * Îlot Vue de l'écran Questions. Le sujet se lit de haut en bas et chaque élément s'ouvre sur place ;
 * la liste des questions et l'aperçu de la copie s'affichent ou se masquent. Le texte et le LaTeX
 * sont deux autres vues du même modèle (lib/subject.js).
 */
import { computed, nextTick, onBeforeUnmount, onBeforeUpdate, onMounted, onUpdated, provide, reactive, ref, shallowRef, toRaw, watch } from 'vue';
import MenuButton from '../components/MenuButton.vue';
import SubjectBlock from '../components/SubjectBlock.vue';
import SubjectBlockForm from '../components/SubjectBlockForm.vue';
import SubjectList from '../components/SubjectList.vue';
import PaperPreview from './PaperPreview.vue';
import { createAutosave, createSubjectSaver } from '../lib/autosave.js';
import { EDITOR_KEY, createEditorStore } from '../lib/editorStore.js';
import { toLatex } from '../lib/latexFormat.js';
import { richToHtml } from '../lib/richText.js';
import { appendixLetters, incompleteReason, issues, pointsLabel, questionNumber, questions, totalPoints } from '../lib/subject.js';
import { createTabs } from '../lib/tabs.js';
import { parseText, toText } from '../lib/textFormat.js';

const props = defineProps({
    subject: { type: Array, required: true },
    examTitle: { type: String, default: '' },
    initialMode: { type: String, default: 'form' },
    /** Adresse d'enregistrement (PUT JSON) ; sans elle, l'éditeur ne sauvegarde pas. */
    saveUrl: { type: String, default: '' },
    csrfToken: { type: String, default: '' },
    /** Version du sujet chargé (SubjectMapper::version) : un sujet modifié ailleurs entre-temps n'est pas écrasé */
    version: { type: String, default: '' },
    /** Aperçu du barème d'une question (GET JSON) ; sans elle, pas d'aperçu. */
    scoringPreviewUrl: { type: String, default: '' },
    helpUrl: { type: String, default: '/aide#bareme-detaille' },
    /** Envoi des images (POST multipart) ; leurs adresses sont « imagesUrl/nom ». Sans elle, pas d'images. */
    imagesUrl: { type: String, default: '' },
    /** Noms des images déjà envoyées pour cette épreuve */
    images: { type: Array, default: () => [] },
    /** Réglages de la copie pour l'aperçu (App\Print\CopyBuilder::previewSettings) : date, code, identification, consignes… */
    paper: { type: Object, default: () => ({}) },
    /** Liens du menu « Autres actions » : [{ label, href, download?, newTab? }] */
    links: { type: Array, default: () => [] },
});

const KINDS = [
    { id: 'question', label: 'Question' },
    { id: 'group', label: 'Texte commun' },
    { id: 'section', label: 'Section' },
    { id: 'appendix', label: 'Annexe' },
];

/* Enregistrement automatique */
const SAVE_LABELS = { saved: 'Enregistré', pending: 'Modifications en attente', saving: 'Enregistrement…', error: 'Non enregistré' };
const save = reactive({ state: 'saved', error: '', code: '' });
/* Copies générées et scans déposés : l'enseignant a accepté que les notes changent (une fois pour la page) */
const regrade = ref(false);
const saver = createSubjectSaver({
    url: props.saveUrl,
    csrfToken: props.csrfToken,
    version: props.version,
    onSaved: (version) => {
        outdated.value = false;
        tabs?.saved(version);
    },
});
const autosave = createAutosave({
    save: (items) => (props.saveUrl ? saver.save(items, { regrade: regrade.value }) : Promise.resolve()),
    onChange: (status) => Object.assign(save, status),
});

const confirmRegrade = () => {
    regrade.value = true;
    autosave.flush();
};

/* Sujet verrouillé : abandonner les modifications refusées en rechargeant le sujet enregistré */
let discarding = false;
const discardChanges = () => {
    discarding = true;
    window.location.reload();
};

/* Même sujet ouvert dans un autre onglet : prévenir dès l'ouverture, puis quand l'autre onglet enregistre */
const title = ref(null);
const otherTabs = ref(0);
const tabsDismissed = ref(false);
const outdated = ref(false);
const pageUrl = window.location.pathname;
let tabs = null;
const bar = ref(null);
/* Un message de la barre disparaît avec le bouton qui avait le focus (Réessayer, Fermer…) : le titre le reprend */
let barHadFocus = false;
onBeforeUpdate(() => {
    barHadFocus = Boolean(bar.value?.contains(document.activeElement));
});
onUpdated(() => {
    if (barHadFocus && document.activeElement === document.body) title.value.focus({ preventScroll: true });
});
const stale = computed(() => save.state === 'error' && save.code === 'stale');
const tabNotice = computed(() => {
    if (stale.value) return '';
    if (outdated.value) return 'Ce sujet vient d\'être modifié dans un autre onglet : la version affichée ici est dépassée.';
    if (otherTabs.value && !tabsDismissed.value) return 'Ce sujet est aussi ouvert dans un autre onglet. Modifiez-le dans un seul onglet à la fois.';
    return '';
});
const dismissTabs = () => {
    tabsDismissed.value = true;
    title.value.focus();
};
const reload = () => window.location.reload();
const openTabs = () => {
    if (!props.saveUrl) return;
    tabs = createTabs({
        name: `tickly-sujet:${props.saveUrl}`,
        onOthers: (count) => {
            otherTabs.value = count;
            if (!count) tabsDismissed.value = false;
        },
        onSaved: (version) => (outdated.value = version !== saver.version),
    });
};
const closeTabs = () => {
    tabs?.close();
    tabs = null;
};
const onPageShow = (event) => {
    if (event.persisted && !tabs) openTabs();
};
const onVisible = () => {
    if (document.visibilityState === 'visible') tabs?.refresh();
};

/* Conflit : la version de cet onglet remplace celle enregistrée ailleurs */
const keepMine = () => {
    applyText();
    saver.overwrite();
    autosave.flush();
    title.value.focus();
};

/* Prévenir avant de quitter la page avec des modifications non envoyées */
const beforeUnload = (event) => {
    if (discarding || !autosave.hasUnsavedChanges()) return;
    if (!stale.value) autosave.flush();
    event.preventDefault();
};
/* Les liens de Tickly (Turbo) ne passent pas par beforeunload : en cas de conflit, rien ne serait enregistré */
const beforeVisit = (event) => {
    if (!stale.value || discarding) return;
    if (window.confirm('Vos dernières modifications ne sont pas enregistrées. Quitter cette page et les abandonner ?')) discarding = true;
    else event.preventDefault();
};

/* Sujet : rien d'ouvert à l'arrivée, sauf si la seule question est encore vide */
const editor = createEditorStore(props.subject, {
    onChange: (items) => autosave.schedule(items),
    selected: props.subject.length === 1 && incompleteReason(props.subject[0]) ? 0 : -1,
});
const items = computed(() => editor.state.items);
const selected = computed(() => editor.state.selected);
const images = reactive({ uploadUrl: props.imagesUrl, csrfToken: props.csrfToken, names: [...props.images] });
provide(EDITOR_KEY, editor);
provide('scoringPreviewUrl', props.scoringPreviewUrl);
provide('helpUrl', props.helpUrl);
provide('images', images);

const letters = computed(() => appendixLetters(items.value));
const render = (text, inline = false) => richToHtml(text, { inline, letters: letters.value, imageUrl: props.imagesUrl ? (name) => `${props.imagesUrl}/${name}` : null });
const questionCount = computed(() => questions(items.value).length);
const problems = computed(() => items.value.map((x) => incompleteReason(x, { images: props.imagesUrl ? images.names : null, letters: letters.value })));
const incomplete = computed(() => problems.value.flatMap((problem, i) => (problem ? [i] : [])));
const nameOf = (i) => {
    const x = items.value[i];
    if (x.k === 'q') return `la question ${questionNumber(items.value, i)}`;
    if (x.k === 'ann') return `l'annexe ${letters.value[x.id]}`;
    return `${x.k === 'sec' ? 'la section' : 'le texte commun'} ${x.t || 'sans titre'}`;
};

/* Une clé stable par élément : déplacer une question ne recrée pas les autres */
const keys = new WeakMap();
let lastKey = 0;
const keyOf = (item) => {
    const raw = toRaw(item);
    if (!keys.has(raw)) keys.set(raw, ++lastKey);
    return keys.get(raw);
};

/* Liste et aperçu : à côté du sujet s'il y a la place, sinon en panneau. Le choix de la liste est retenu sur cet appareil. */
const LIST_KEY = 'tickly-liste-questions';
const storedList = () => {
    try {
        return localStorage.getItem(LIST_KEY) !== 'masquee';
    } catch {
        return true;
    }
};
const width = ref(window.innerWidth);
const wantList = ref(storedList());
const wantPreview = ref(false);
const listDialogOpen = ref(false);
const previewDialogOpen = ref(false);
const previewRoom = computed(() => width.value >= 1100);
const previewInline = computed(() => wantPreview.value && previewRoom.value);
const listRoom = computed(() => width.value >= (previewInline.value ? 1400 : 760));
const listInline = computed(() => wantList.value && listRoom.value);
const listButton = ref(null);
const previewButton = ref(null);
const listDialog = ref(null);
const previewDialog = ref(null);

const setList = (visible) => {
    wantList.value = visible;
    try {
        localStorage.setItem(LIST_KEY, visible ? 'visible' : 'masquee');
    } catch {
        // Stockage refusé par le navigateur : le choix vaut pour cette page
    }
};
const toggleList = () => {
    if (listRoom.value) {
        setList(!wantList.value);
        return;
    }
    listDialogOpen.value = true;
    listDialog.value.showModal();
};
const hideList = () => {
    setList(false);
    listButton.value?.focus();
};
const togglePreview = () => {
    if (previewRoom.value) {
        wantPreview.value = !wantPreview.value;
        return;
    }
    previewDialogOpen.value = true;
    previewDialog.value.showModal();
};
const hidePreview = () => {
    wantPreview.value = false;
    previewButton.value?.focus();
};
const onResize = () => {
    width.value = window.innerWidth;
};

const scrollBehavior = () => (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');

/* L'élément choisi reste visible dans l'aperçu : la région défile jusqu'à lui (sans faire défiler la page) */
const previewScroll = ref(null);
watch([selected, previewInline], async () => {
    await nextTick();
    const box = previewScroll.value;
    const target = box?.querySelector('.is-selected');
    if (!target) return;
    const top = target.getBoundingClientRect().top - box.getBoundingClientRect().top + box.scrollTop;
    if (top < box.scrollTop || top + target.offsetHeight > box.scrollTop + box.clientHeight) {
        box.scrollTo({ top: Math.max(0, top - 24), behavior: scrollBehavior() });
    }
});

/* Ouvrir, fermer, ajouter : le focus va toujours sur un élément utile */
const rows = [];
const setRow = (i, el) => {
    rows[i] = el;
};
let openForm = null;
const setOpenForm = (component) => {
    if (component) openForm = component;
};
const focusEditButton = async (i) => {
    await nextTick();
    const button = rows[i]?.querySelector('.block-read__edit');
    if (button) button.focus();
    else document.querySelector('.editor__add button')?.focus();
};
const showSelected = async () => {
    await nextTick();
    openForm?.focusFirstField();
    rows[selected.value]?.scrollIntoView({ block: 'start', behavior: scrollBehavior() });
};
const pick = (i) => {
    if (mode.value !== 'form') setMode('form');
    editor.select(i);
    showSelected();
};
const pickFromDialog = (i) => {
    listDialog.value.close();
    pick(i);
};
const close = (i) => {
    editor.select(-1);
    focusEditButton(i);
};
const add = (kind) => {
    ({ question: editor.addQuestion, group: editor.addGroup, section: editor.addSection, appendix: editor.addAppendix })[kind]();
    showSelected();
};
const addAtEnd = (kind) => {
    // Les annexes restent en fin de sujet : on ajoute avant elles
    const firstAppendix = items.value.findIndex((x) => x.k === 'ann');
    editor.select((firstAppendix < 0 ? items.value.length : firstAppendix) - 1);
    add(kind);
};
const onMoved = async () => {
    await nextTick();
    rows[selected.value]?.scrollIntoView({ block: 'nearest', behavior: scrollBehavior() });
    openForm?.focusMenu();
};

/* Annuler une suppression ou un collage */
const undo = shallowRef(null);
const undoButton = ref(null);
const offerUndo = (action) => {
    undo.value = action;
    editor.announce(`${action.label}. Bouton Annuler disponible.`);
};
const remove = async (label) => {
    const at = selected.value;
    const kind = items.value[at].k;
    const restore = editor.remove();
    offerUndo({
        label: `${label} ${kind === 'grp' ? 'supprimé ; ses questions restent' : 'supprimée'}`,
        at,
        undo: () => focusEditButton(restore()),
    });
    await nextTick();
    undoButton.value?.focus();
};
const runUndo = () => {
    const action = undo.value;
    undo.value = null;
    action.undo();
    editor.announce('Action annulée');
    if (action.at === undefined) openForm?.focusFirstField();
};
const dismissUndo = () => {
    const { at } = undo.value;
    undo.value = null;
    if (at === undefined) openForm?.focusFirstField();
    else focusEditButton(Math.min(at, items.value.length - 1));
};

/* Texte et LaTeX : le sujet entier */
const mode = ref('form');
const source = ref('');
const sourceField = ref(null);
const textStatus = ref('');
const textIssues = ref([]);
const latex = computed(() => toLatex(items.value));
const setMode = (next) => {
    applyText();
    mode.value = next;
    if (next === 'form') return;
    editor.select(-1);
    undo.value = null;
    if (next === 'text') {
        source.value = toText(items.value);
        textStatus.value = '';
        textIssues.value = [];
    }
};
const showSource = async (next) => {
    setMode(next);
    await nextTick();
    sourceField.value?.focus();
};

const showForm = () => {
    setMode('form');
    title.value.focus();
};

let parseTimer = null;
const applyText = () => {
    if (parseTimer === null) return;
    clearTimeout(parseTimer);
    parseTimer = null;
    editor.replaceAll(parseText(source.value));
    const count = (k) => items.value.filter((x) => x.k === k).length;
    const plural = (n, word) => `${n} ${word}${n > 1 ? 's' : ''}`;
    textStatus.value = `${plural(questionCount.value, 'question')}, ${plural(count('sec'), 'section')}, ${count('grp')} texte${count('grp') > 1 ? 's' : ''} commun${count('grp') > 1 ? 's' : ''} reconnus`;
    textIssues.value = issues(items.value, { images: props.imagesUrl ? images.names : null });
};
const onTextInput = () => {
    clearTimeout(parseTimer);
    parseTimer = setTimeout(applyText, 300);
};

const menu = computed(() => [
    ...(mode.value === 'text' ? [] : [{ label: 'Modifier tout le sujet en texte', run: () => showSource('text') }]),
    ...(mode.value === 'latex' ? [] : [{ label: 'Voir le sujet en LaTeX', run: () => showSource('latex') }]),
    ...props.links,
]);

if (['text', 'latex'].includes(props.initialMode)) setMode(props.initialMode);

onMounted(() => {
    window.addEventListener('beforeunload', beforeUnload);
    window.addEventListener('pagehide', closeTabs);
    window.addEventListener('pageshow', onPageShow);
    document.addEventListener('visibilitychange', onVisible);
    document.addEventListener('turbo:before-visit', beforeVisit);
    openTabs();
    window.addEventListener('resize', onResize);
});
onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', beforeUnload);
    window.removeEventListener('pagehide', closeTabs);
    window.removeEventListener('pageshow', onPageShow);
    document.removeEventListener('visibilitychange', onVisible);
    document.removeEventListener('turbo:before-visit', beforeVisit);
    closeTabs();
    window.removeEventListener('resize', onResize);
    // Quitter l'écran sans perdre la dernière saisie
    applyText();
    if (!discarding) autosave.flush();
});
</script>
