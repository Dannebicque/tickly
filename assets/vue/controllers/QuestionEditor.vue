<template>
    <div>
        <div class="row save-state" style="justify-content: flex-end; margin: -8px 0 12px">
            <p role="status" class="row">
                <span class="badge" :class="{ 'badge--ok': save.state === 'saved', 'badge--warn': save.state === 'error' }">
                    <svg v-if="save.state === 'saved'" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5 9-10" fill="none" stroke="currentColor" stroke-width="3" /></svg>
                    {{ SAVE_LABELS[save.state] }}
                </span>
                <span v-if="save.state === 'error'" class="save-state__error">{{ save.error }}</span>
            </p>
            <button v-if="save.state === 'error' && save.code === 'regrade'" type="button" class="btn btn--sm btn--primary" @click="confirmRegrade">Recalculer les notes et enregistrer</button>
            <button v-else-if="save.state === 'error' && save.code === 'locked'" type="button" class="btn btn--sm" @click="discardChanges">Revenir au sujet enregistré</button>
            <button v-else-if="save.state === 'error'" type="button" class="btn btn--sm" @click="autosave.flush()">Réessayer</button>
        </div>

        <div class="editor">
            <SubjectList @pick="pick" @add="add" />

            <div>
                <div class="tabs" role="tablist" aria-label="Mode de saisie" @keydown="onTabKey">
                    <button
                        v-for="tab in TABS"
                        :id="`tab-${tab.id}`"
                        :key="tab.id"
                        :ref="(el) => (tabRefs[tab.id] = el)"
                        role="tab"
                        type="button"
                        :aria-controls="`panel-${tab.id}`"
                        :aria-selected="String(mode === tab.id)"
                        :tabindex="mode === tab.id ? 0 : -1"
                        @click="setMode(tab.id)"
                    >{{ tab.label }}</button>
                </div>

                <div id="panel-form" role="tabpanel" aria-labelledby="tab-form" :hidden="mode !== 'form'">
                    <ItemForm ref="itemForm" @removed="focusAddButton" />
                </div>

                <div id="panel-text" role="tabpanel" aria-labelledby="tab-text" :hidden="mode !== 'text'">
                    <label for="source-text" class="sr-only">Sujet au format texte</label>
                    <textarea id="source-text" v-model="source" class="code" spellcheck="false" aria-describedby="source-text-hint" @input="onTextInput"></textarea>
                    <p id="source-text-hint" class="hint">
                        <code>## Titre</code> ouvre une section. <code>&gt;&gt;&gt; Titre</code> ouvre un texte commun, suivi du texte puis de ses questions, fermé par <code>&lt;&lt;&lt;</code>.
                        <code># Énoncé {2 pts}</code> ouvre une question, <code>+</code> bonne réponse, <code>-</code> mauvaise.
                        Entre accolades : <code>multiple</code>, ou <code>rédigée, 6 lignes</code> pour une réponse écrite. Formules entre <code>$…$</code>, code entre accents graves ou entre deux lignes <code>```</code>.
                    </p>
                    <div class="note" role="status">
                        <template v-if="textStatus">{{ textStatus }}</template>
                        <ul v-if="textIssues.length" class="issues"><li v-for="issue in textIssues" :key="issue">{{ issue }}</li></ul>
                    </div>
                </div>

                <div id="panel-latex" role="tabpanel" aria-labelledby="tab-latex" :hidden="mode !== 'latex'">
                    <label for="source-latex" class="sr-only">Sujet au format LaTeX</label>
                    <textarea id="source-latex" class="code" spellcheck="false" readonly aria-describedby="source-latex-hint" :value="latex"></textarea>
                    <p id="source-latex-hint" class="hint">
                        Environnements compatibles Auto Multiple Choice (<code>question</code>, <code>questionmult</code>, <code>choices</code>).
                        Ce mode est pour l'instant en lecture seule : il sert à reprendre le sujet dans Auto Multiple Choice. La saisie en LaTeX arrive dans une prochaine version.
                    </p>
                </div>
            </div>

            <div class="editor__preview">
                <div class="sticky">
                    <div class="editor__preview-head">
                        <h2 id="preview-title">Aperçu de la copie</h2>
                        <a v-if="sampleCopyUrl" class="btn btn--ghost" :href="sampleCopyUrl" target="_blank" rel="noopener">Copie d'exemple en PDF<span class="sr-only"> (nouvel onglet)</span></a>
                    </div>
                    <p class="hint" style="margin: 0 0 8px">Questions et réponses dans l'ordre du sujet ; sur les copies, elles sont mélangées si vous l'avez choisi.</p>
                    <!-- Région défilante, atteignable au clavier : la copie entière reste lisible à côté du formulaire -->
                    <div ref="previewScroll" class="editor__preview-scroll" tabindex="0" aria-labelledby="preview-title">
                        <PaperPreview :items="editor.state.items" :exam-title="examTitle" v-bind="paper" :selected="editor.state.selected" :image-base="imagesUrl" interactive />
                    </div>
                </div>
            </div>
        </div>

        <p class="sr-only" role="status">{{ editor.state.announcement }}</p>
    </div>
</template>

<script setup>
/*
 * Îlot Vue de l'écran Questions : liste du sujet, trois modes de saisie
 * (formulaire, texte, LaTeX) sur un même modèle, et aperçu de la copie.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, provide, reactive, ref, watch } from 'vue';
import ItemForm from '../components/ItemForm.vue';
import SubjectList from '../components/SubjectList.vue';
import PaperPreview from './PaperPreview.vue';
import { createAutosave, putSubject } from '../lib/autosave.js';
import { EDITOR_KEY, createEditorStore } from '../lib/editorStore.js';
import { toLatex } from '../lib/latexFormat.js';
import { issues, questions } from '../lib/subject.js';
import { parseText, toText } from '../lib/textFormat.js';

const props = defineProps({
    subject: { type: Array, required: true },
    examTitle: { type: String, default: '' },
    initialMode: { type: String, default: 'form' },
    /** Adresse d'enregistrement (PUT JSON) ; sans elle, l'éditeur ne sauvegarde pas (design system). */
    saveUrl: { type: String, default: '' },
    csrfToken: { type: String, default: '' },
    /** Aperçu du barème d'une question (GET JSON) ; sans elle, pas d'aperçu (design system). */
    scoringPreviewUrl: { type: String, default: '' },
    helpUrl: { type: String, default: '/aide#bareme-detaille' },
    /** Envoi des images (POST multipart) ; leurs adresses sont « imagesUrl/nom ». Sans elle, pas d'images (design system). */
    imagesUrl: { type: String, default: '' },
    /** Noms des images déjà envoyées pour cette épreuve */
    images: { type: Array, default: () => [] },
    /** Réglages de la copie pour l'aperçu (App\Print\CopyBuilder::previewSettings) : date, code, identification, consignes… */
    paper: { type: Object, default: () => ({}) },
    /** Copie d'exemple réellement imprimée (PDF) ; sans elle, pas de lien (design system) */
    sampleCopyUrl: { type: String, default: '' },
});

const SAVE_LABELS = { saved: 'Enregistré', pending: 'Modifications en attente', saving: 'Enregistrement…', error: 'Non enregistré' };
const save = reactive({ state: 'saved', error: '', code: '' });
/* Copies générées et scans déposés : l'enseignant a accepté que les notes changent (une fois pour la page) */
const regrade = ref(false);
const autosave = createAutosave({
    save: (items) => (props.saveUrl ? putSubject(props.saveUrl, props.csrfToken, items, fetch, { regrade: regrade.value }) : Promise.resolve()),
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

/* Prévenir avant de quitter la page avec des modifications non envoyées */
const beforeUnload = (event) => {
    if (discarding || !autosave.hasUnsavedChanges()) return;
    autosave.flush();
    event.preventDefault();
};
onMounted(() => window.addEventListener('beforeunload', beforeUnload));
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload));

const TABS = [
    { id: 'form', label: 'Formulaire' },
    { id: 'text', label: 'Texte' },
    { id: 'latex', label: 'LaTeX' },
];

const editor = createEditorStore(props.subject, { onChange: (items) => autosave.schedule(items) });

/* L'élément choisi reste visible dans l'aperçu : la région défile jusqu'à lui (sans faire défiler la page) */
const previewScroll = ref(null);
watch(() => editor.state.selected, () => nextTick(() => {
    const box = previewScroll.value;
    const target = box?.querySelector('.is-selected');
    if (!box || !target) return;
    const top = target.getBoundingClientRect().top - box.getBoundingClientRect().top + box.scrollTop;
    if (top < box.scrollTop || top + target.offsetHeight > box.scrollTop + box.clientHeight) {
        const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        box.scrollTo({ top: Math.max(0, top - 24), behavior: reduce ? 'auto' : 'smooth' });
    }
}));
provide(EDITOR_KEY, editor);
provide('scoringPreviewUrl', props.scoringPreviewUrl);
provide('helpUrl', props.helpUrl);
const images = reactive({ uploadUrl: props.imagesUrl, csrfToken: props.csrfToken, names: [...props.images] });
provide('images', images);

const mode = ref('form');
const tabRefs = {};
const itemForm = ref(null);
const source = ref('');
const textStatus = ref('');
const textIssues = ref([]);
const latex = computed(() => toLatex(editor.state.items));

const setMode = (next) => {
    mode.value = next;
    if (next === 'text') {
        source.value = toText(editor.state.items);
        textStatus.value = '';
        textIssues.value = [];
    }
};

setMode(TABS.some((t) => t.id === props.initialMode) ? props.initialMode : 'form');

/* Motif ARIA des onglets : flèches gauche/droite, Début, Fin. */
const onTabKey = (event) => {
    const ids = TABS.map((t) => t.id);
    let i = ids.indexOf(mode.value);
    if (event.key === 'ArrowRight') i = (i + 1) % ids.length;
    else if (event.key === 'ArrowLeft') i = (i + ids.length - 1) % ids.length;
    else if (event.key === 'Home') i = 0;
    else if (event.key === 'End') i = ids.length - 1;
    else return;
    event.preventDefault();
    setMode(ids[i]);
    tabRefs[ids[i]]?.focus();
};

let parseTimer;
const onTextInput = () => {
    clearTimeout(parseTimer);
    parseTimer = setTimeout(() => {
        editor.replaceAll(parseText(source.value));
        const items = editor.state.items;
        const count = (k) => items.filter((x) => x.k === k).length;
        const plural = (n, word) => `${n} ${word}${n > 1 ? 's' : ''}`;
        textStatus.value = `${plural(questions(items).length, 'question')}, ${plural(count('sec'), 'section')}, ${count('grp')} texte${count('grp') > 1 ? 's' : ''} commun${count('grp') > 1 ? 's' : ''} reconnus`;
        textIssues.value = issues(items, { images: props.imagesUrl ? images.names : null });
    }, 300);
};

const pick = async (i) => {
    editor.select(i);
    setMode('form');
    await nextTick();
    itemForm.value?.focusFirstField();
};

const add = async (kind) => {
    if (kind === 'question') editor.addQuestion();
    else if (kind === 'group') editor.addGroup();
    else if (kind === 'appendix') editor.addAppendix();
    else editor.addSection();
    setMode('form');
    await nextTick();
    itemForm.value?.focusFirstField();
};

const focusAddButton = () => nextTick(() => document.querySelector('.subject-add .btn')?.focus());
</script>
