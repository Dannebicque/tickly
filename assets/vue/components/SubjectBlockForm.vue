<template>
    <form ref="form" class="block-form" :aria-labelledby="`${uid}-title`" @submit.prevent @keydown.esc="onEscape">
        <div class="block-form__head">
            <component :is="headingLevel(editor.state.items, index)" :id="`${uid}-title`" class="block-form__title">{{ title }}</component>
            <div v-if="item.k === 'q'" class="block-form__points">
                <label :for="`${uid}-points`">Points</label>
                <input :id="`${uid}-points`" v-model.number="item.p" type="number" min="0" step="0.5" @input="editor.touch()">
            </div>
            <MenuButton ref="menu" :items="actions" :aria-label="`Actions : ${title.toLowerCase()}`" />
        </div>

        <!-- Question -->
        <template v-if="item.k === 'q'">
            <RichField :id="`${uid}-statement`" ref="rich" v-model="item.e" v-model:image-open="imageOpen" label="Énoncé" :render="render" :appendices="appendices" :with-image="Boolean(images.uploadUrl)" @update:model-value="editor.touch()">
                <p v-for="problem in textProblems" :key="problem" class="field-error">{{ capitalize(problem) }}.</p>
                <ImageInsert v-if="imageOpen" :targets="imageTargets" @inserted="onImage" />
            </RichField>

            <fieldset class="segmented">
                <legend>Type de réponse</legend>
                <div class="segmented__choices">
                    <label v-for="t in TYPES" :key="t.value"><input type="radio" :name="`${uid}-type`" :value="t.value" :checked="item.ty === t.value" @change="editor.setType(t.value)"><span>{{ t.label }}</span></label>
                </div>
            </fieldset>

            <fieldset v-if="item.ty !== 'o'" class="answers">
                <legend>Réponses</legend>
                <p :id="`${uid}-answers-hint`" class="hint">
                    {{ item.ty === 'm' ? 'Cochez les bonnes réponses.' : 'Cochez la bonne réponse.' }}
                    <span class="answers__keys"><kbd>Entrée</kbd> ajoute une réponse, <kbd>Alt</kbd> <kbd>↑</kbd> <kbd>↓</kbd> la déplace.</span>
                </p>
                <ul>
                    <li v-for="(answer, j) in item.a" :key="j" :class="{ 'is-ok': answer.ok }">
                        <label class="answers__ok">
                            <input :type="item.ty === 'm' ? 'checkbox' : 'radio'" :name="`${uid}-correct`" :checked="answer.ok" @change="editor.setCorrect(j, $event.target.checked)">
                            <span aria-hidden="true">{{ LETTERS[j] }}</span><span class="sr-only">Réponse {{ LETTERS[j] }} juste</span>
                        </label>
                        <span class="answers__field">
                            <input
                                v-model="answer.t"
                                type="text"
                                :aria-label="`Texte de la réponse ${LETTERS[j]}`"
                                :aria-describedby="`${uid}-answers-hint`"
                                @input="editor.touch()"
                                @keydown.enter.prevent="onEnter($event, j)"
                                @keydown.alt.up.prevent="moveAnswer(j, -1)"
                                @keydown.alt.down.prevent="moveAnswer(j, 1)"
                                @paste="onPaste($event, j)"
                            >
                            <span v-if="isMarkedUp(answer.t)" class="answers__result serif" v-html="render(answer.t, true)"></span>
                        </span>
                        <MenuButton :aria-label="`Actions : réponse ${LETTERS[j]}`" :items="answerActions(j)">
                            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><circle cx="12" cy="5" r="2.2" /><circle cx="12" cy="12" r="2.2" /><circle cx="12" cy="19" r="2.2" /></svg>
                        </MenuButton>
                    </li>
                </ul>
                <button v-if="item.a.length < LETTERS.length" class="btn btn--ghost answers__add" type="button" @click="addAnswer(item.a.length - 1)">+ Ajouter une réponse</button>
                <p v-else class="hint">{{ LETTERS.length }} réponses au plus, de A à {{ LETTERS.at(-1) }}.</p>
                <p v-if="!item.a.some((a) => a.ok)" class="field-error">Cochez au moins une bonne réponse.</p>
            </fieldset>

            <fieldset v-else class="answer-lines">
                <legend>Zone de réponse sur la copie</legend>
                <div class="answer-lines__fields">
                    <div>
                        <label :for="`${uid}-lines`">Lignes</label>
                        <input :id="`${uid}-lines`" v-model.number="item.l" type="number" min="1" :max="ANSWER_LINES.maxCount" step="1" inputmode="numeric" @input="editor.touch()">
                    </div>
                    <div>
                        <label :for="`${uid}-line-height`">Hauteur (mm)</label>
                        <input :id="`${uid}-line-height`" v-model.number="item.lh" type="number" :min="ANSWER_LINES.minHeight" :max="ANSWER_LINES.maxHeight" step="0.5" inputmode="decimal" :placeholder="frNumber(ANSWER_LINES.height)" :aria-describedby="`${uid}-lines-hint`" @input="editor.touch()">
                    </div>
                    <label class="check"><input type="checkbox" :checked="lines.dots" @change="setDots($event.target.checked)"> Lignes pointillées</label>
                </div>
                <p :id="`${uid}-lines-hint`" class="hint">Hauteur d'une ligne : {{ frNumber(ANSWER_LINES.height) }} mm si vous laissez vide, entre {{ frNumber(ANSWER_LINES.minHeight) }} et {{ frNumber(ANSWER_LINES.maxHeight) }} mm. <span aria-live="polite">Le cadre fait {{ frNumber(lines.count * lines.height / 10) }} cm de haut.</span></p>
                <p class="hint">Vous corrigez sur papier en cochant la note dans la zone « Réservé à l'enseignant » ({{ gradingSteps(item.p).map(frNumber).join(', ') }}), avant de scanner.</p>
            </fieldset>

            <details v-if="item.ty !== 'o' || parentGroup >= 0" class="settings">
                <summary><b>Réglages</b><span class="note">{{ settings }}</span></summary>
                <div class="settings__body">
                    <label v-if="parentGroup >= 0" class="check"><input v-model="item.g" type="checkbox" @change="editor.touch()"> Rattachée au texte commun « {{ editor.state.items[parentGroup].t || 'sans titre' }} », imprimée sous ce texte</label>
                    <template v-if="item.ty !== 'o'">
                        <label class="check"><input v-model="item.o" type="checkbox" :aria-describedby="`${uid}-order-hint`" @change="editor.touch()"> Garder les réponses dans cet ordre</label>
                        <p :id="`${uid}-order-hint`" class="hint settings__hint">Même si l'épreuve mélange les réponses. Utile pour une échelle (0 à 4) ou « aucune de ces réponses ».</p>
                        <ScoringDetails :item="item" :section="sectionOf(editor.state.items, index)" />
                    </template>
                </div>
            </details>
        </template>

        <!-- Section, texte commun ou annexe -->
        <template v-else>
            <p v-if="item.k === 'ann'" class="hint block-form__lead">Imprimée à la fin de chaque copie, sur une page à part, après les questions. Les annexes sont lettrées A, B, C… dans l'ordre du sujet.</p>
            <div class="field">
                <label :for="`${uid}-name`">{{ item.k === 'sec' ? 'Titre de la section' : 'Titre (facultatif)' }}</label>
                <input :id="`${uid}-name`" v-model="item.t" type="text" :aria-describedby="item.k === 'sec' ? `${uid}-name-hint` : undefined" @input="editor.touch()">
                <p v-if="item.k === 'sec'" :id="`${uid}-name-hint`" class="hint">Au mélange, les questions restent dans leur section et les sections gardent leur ordre.</p>
            </div>
            <div v-if="item.k === 'ann'" class="field">
                <label :for="`${uid}-key`">Clé de renvoi</label>
                <input :id="`${uid}-key`" :value="item.id" type="text" class="code" spellcheck="false" autocomplete="off" :aria-describedby="`${uid}-key-hint`" @change="renameKey">
                <p :id="`${uid}-key-hint`" class="hint">Dans une question, <code>[annexe:{{ item.id }}]</code> s'imprime « annexe {{ letters[item.id] }} ». Minuscules, chiffres et tirets ; si vous la changez, les renvois suivent.</p>
            </div>
            <RichField :id="`${uid}-text`" ref="rich" v-model:image-open="imageOpen" :model-value="item.x ?? ''" :label="TEXT[item.k].label" :hint="TEXT[item.k].hint" :render="render" :appendices="item.k === 'grp' ? appendices : []" :with-image="item.k !== 'sec' && Boolean(images.uploadUrl)" @update:model-value="setText">
                <p v-for="problem in textProblems" :key="problem" class="field-error">{{ capitalize(problem) }}.</p>
                <ImageInsert v-if="imageOpen" :targets="imageTargets" @inserted="onImage" />
            </RichField>
            <details v-if="item.k === 'sec'" class="settings">
                <summary><b>Réglages</b><span class="note">{{ settings }}</span></summary>
                <div class="settings__body">
                    <label class="check"><input v-model="item.o" type="checkbox" :aria-describedby="`${uid}-section-order-hint`" @change="editor.touch()"> Garder les questions de cette section dans l'ordre</label>
                    <p :id="`${uid}-section-order-hint`" class="hint settings__hint">Même si l'épreuve mélange les questions. Utile pour des questions qui se suivent.</p>
                    <p class="hint">Barème de la section, facultatif : il s'applique aux questions qui la suivent, en plus du barème de l'épreuve. <a :href="helpUrl">Tous les réglages</a></p>
                    <div class="field">
                        <label :for="`${uid}-scoring-single`">Barème des questions à une seule réponse</label>
                        <input :id="`${uid}-scoring-single`" v-model="item.ss" type="text" class="code" spellcheck="false" autocomplete="off" :aria-describedby="`${uid}-scoring-single-hint`" @input="editor.touch()">
                        <p :id="`${uid}-scoring-single-hint`" class="hint">Par exemple juste=2, faux=-1.</p>
                    </div>
                    <div class="field">
                        <label :for="`${uid}-scoring-multiple`">Barème des questions à plusieurs réponses</label>
                        <input :id="`${uid}-scoring-multiple`" v-model="item.sm" type="text" class="code" spellcheck="false" autocomplete="off" :aria-describedby="`${uid}-scoring-multiple-hint`" @input="editor.touch()">
                        <p :id="`${uid}-scoring-multiple-hint`" class="hint">Par exemple retrait=3 ou toutourien=2.</p>
                    </div>
                </div>
            </details>
        </template>

        <div class="block-form__foot">
            <button v-if="item.k !== 'ann'" type="button" class="btn" @click="$emit('add', 'question')">+ {{ item.k === 'grp' || item.g ? 'Question sur ce texte' : 'Question suivante' }}</button>
            <button type="button" class="btn btn--ghost block-form__close" @click="$emit('close')">Fermer <kbd aria-hidden="true">Échap</kbd></button>
        </div>
    </form>
</template>

<script setup>
/*
 * L'élément ouvert du sujet, modifié sur place : l'énoncé et les réponses d'abord, le reste dans « Réglages »,
 * dont la ligne résume les choix. Échap ferme ; l'éditeur rend alors le focus au bouton « Modifier ».
 */
import { computed, inject, nextTick, ref, useId } from 'vue';
import { EDITOR_KEY } from '../lib/editorStore.js';
import { appendTo } from '../lib/images.js';
import { isMarkedUp } from '../lib/richText.js';
import { sectionOf } from '../lib/scoring.js';
import { ANSWER_LINES, LETTERS, answerLines, appendixLetters, frNumber, gradingSteps, groupOf, headingLevel, imageProblems, itemTexts, pastedAnswers, questionNumber, referenceProblems } from '../lib/subject.js';
import ImageInsert from './ImageInsert.vue';
import MenuButton from './MenuButton.vue';
import RichField from './RichField.vue';
import ScoringDetails from './ScoringDetails.vue';

const props = defineProps({
    index: { type: Number, required: true },
    /** Texte du sujet → HTML sûr : (texte, surUneLigne) */
    render: { type: Function, required: true },
});
const emit = defineEmits(['add', 'close', 'moved', 'remove', 'undoable']);

const TYPES = [
    { value: 'u', label: 'Une bonne réponse' },
    { value: 'm', label: 'Plusieurs bonnes réponses' },
    { value: 'o', label: 'Réponse rédigée' },
];
const TEXT = {
    sec: { label: 'Consigne (facultatif)', hint: 'Imprimée sous le titre, avant les questions. Par exemple : « Une seule bonne réponse par question. »' },
    grp: { label: 'Texte, document ou consigne', hint: "Imprimé une seule fois, juste avant ses questions. Le groupe reste d'un seul bloc au mélange." },
    ann: { label: 'Contenu', hint: 'Document, tableau, programme, extrait de code…' },
};

const editor = inject(EDITOR_KEY);
const helpUrl = inject('helpUrl', '/aide#bareme-detaille');
const images = inject('images', { uploadUrl: '', csrfToken: '', names: [] });
const uid = useId();
const form = ref(null);
const menu = ref(null);
const rich = ref(null);
const imageOpen = ref(false);

const item = computed(() => editor.state.items[props.index]);
const letters = computed(() => appendixLetters(editor.state.items));
const parentGroup = computed(() => groupOf(editor.state.items, props.index - 1));
const lines = computed(() => answerLines(item.value));
const title = computed(() => ({
    q: `Question ${questionNumber(editor.state.items, props.index)}`,
    sec: 'Section',
    grp: 'Texte commun',
    ann: `Annexe ${letters.value[item.value.id]}`,
})[item.value.k]);
const capitalize = (text) => text.charAt(0).toUpperCase() + text.slice(1);
const textProblems = computed(() => [...imageProblems(itemTexts(item.value), images.names), ...referenceProblems(itemTexts(item.value), letters.value)]);
const appendices = computed(() => editor.state.items.filter((x) => x.k === 'ann').map((x) => ({ id: x.id, label: `Annexe ${letters.value[x.id]}${x.t ? ` · ${x.t}` : ''}` })));

/* La ligne « Réglages » dit ce qui est choisi, sans l'ouvrir */
const settings = computed(() => {
    const x = item.value;
    if (x.k === 'sec') return `${x.o ? "questions dans l'ordre" : "ordre de l'épreuve"}, ${x.ss || x.sm ? 'barème particulier' : "barème de l'épreuve"}`;
    return [
        parentGroup.value >= 0 && (x.g ? 'rattachée au texte commun' : 'hors du texte commun'),
        x.ty !== 'o' && (x.o ? "réponses dans l'ordre" : "ordre de l'épreuve"),
        x.ty !== 'o' && (x.s || x.a.some((a) => a.s) ? 'barème particulier' : "barème de l'épreuve"),
    ].filter(Boolean).join(', ');
});

const setText = (text) => {
    item.value.x = text;
    editor.touch();
};
const setDots = (dots) => {
    item.value.d = dots;
    editor.touch();
};
const renameKey = (event) => {
    event.target.value = editor.renameAppendix(item.value, event.target.value);
};

/* Où placer une image envoyée : énoncé ou texte (sur sa ligne), réponse (à la suite) */
const imageTargets = computed(() => {
    const x = item.value;
    const into = (object, field, ownLine) => (markup) => {
        object[field] = appendTo(object[field], markup, ownLine);
        editor.touch();
    };
    if (x.k !== 'q') return [{ label: 'Texte', insert: into(x, 'x', true) }];
    return [
        { label: 'Énoncé', insert: into(x, 'e', true) },
        ...(x.ty === 'o' ? [] : x.a.map((answer, j) => ({ label: `Réponse ${LETTERS[j]}`, insert: into(answer, 't', false) }))),
    ];
});
const onImage = (where) => {
    imageOpen.value = false;
    editor.announce(`Image insérée : ${where.toLowerCase()}`);
    nextTick(() => rich.value?.focusImageButton());
};

const move = (delta) => {
    editor.move(delta);
    emit('moved');
};
const actions = computed(() => [
    { label: 'Monter', disabled: props.index === 0, run: () => move(-1) },
    { label: 'Descendre', disabled: props.index === editor.state.items.length - 1, run: () => move(1) },
    { label: 'Dupliquer', run: () => { editor.duplicate(); emit('moved'); } },
    ...(item.value.k === 'ann' ? [] : [
        { label: 'Ajouter un texte commun après', run: () => emit('add', 'group') },
        { label: 'Ajouter une section après', run: () => emit('add', 'section') },
    ]),
    { label: 'Supprimer', danger: true, run: () => emit('remove', title.value) },
]);

/* Réponses : après chaque action, le focus reste sur un champ utile */
const focusAnswer = (j) => nextTick(() => form.value?.querySelectorAll('.answers__field input')[j]?.focus());
const addAnswer = (j) => {
    if (editor.addAnswer(j)) focusAnswer(j + 1);
};
const onEnter = (event, j) => {
    if (!event.isComposing) addAnswer(j);
};
const moveAnswer = (j, delta) => {
    if (!item.value.a[j + delta]) return;
    editor.moveAnswer(j, delta);
    focusAnswer(j + delta);
};
const removeAnswer = (j) => {
    emit('undoable', { label: `Réponse ${LETTERS[j]} supprimée`, undo: editor.removeAnswer(j) });
    focusAnswer(Math.min(j, item.value.a.length - 1));
};
const answerActions = (j) => [
    { label: 'Monter', keys: 'Alt ↑', disabled: j === 0, run: () => moveAnswer(j, -1) },
    { label: 'Descendre', keys: 'Alt ↓', disabled: j === item.value.a.length - 1, run: () => moveAnswer(j, 1) },
    { label: 'Supprimer', danger: true, disabled: item.value.a.length < 2, run: () => removeAnswer(j) },
];
const onPaste = (event, j) => {
    const rows = pastedAnswers(event.clipboardData?.getData('text'));
    if (rows.length < 2) return;
    event.preventDefault();
    const { count, undo } = editor.pasteAnswers(j, rows);
    const left = rows.length - count;
    emit('undoable', { label: `${count} réponses collées${left ? `, ${left} laissées de côté : ${LETTERS.length} au plus` : ''}`, undo });
    focusAnswer(j + count - 1);
};

const onEscape = (event) => {
    event.preventDefault();
    emit('close');
};

defineExpose({
    focusFirstField: () => form.value?.querySelector('textarea, input[type=text]')?.focus({ preventScroll: true }),
    focusMenu: () => menu.value?.focus(),
});
</script>
