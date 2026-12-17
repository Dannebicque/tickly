<template>
    <form ref="form" @submit.prevent>
        <p v-if="!item">Le sujet est vide. Ajoutez une question, un texte commun ou une section.</p>

        <!-- Section -->
        <template v-else-if="item.k === 'sec'">
            <h2 style="margin-bottom: 14px">Section</h2>
            <div class="field">
                <label for="item-section-title">Titre de la section</label>
                <input id="item-section-title" v-model="item.t" type="text" aria-describedby="item-section-hint" @input="editor.touch()">
                <p id="item-section-hint" class="hint">Imprimé en tête du bloc. Au mélange, les questions restent dans leur section et les sections gardent leur ordre.</p>
            </div>
            <div class="field">
                <label for="item-section-intro">Consigne (facultatif)</label>
                <textarea id="item-section-intro" v-model="item.x" aria-describedby="item-section-intro-hint" @input="editor.touch()"></textarea>
                <p id="item-section-intro-hint" class="hint">Imprimée sous le titre, avant les questions. Par exemple : « Une seule bonne réponse par question. »</p>
            </div>
            <label class="option" style="margin-bottom: 16px">
                <input v-model="item.o" type="checkbox" aria-describedby="item-section-order-hint" @change="editor.touch()">
                <span>
                    <b>Garder les questions de cette section dans l'ordre</b>
                    <span id="item-section-order-hint" class="option__desc">Même si l'épreuve mélange les questions. Utile pour des questions qui se suivent.</span>
                </span>
            </label>
            <details class="panel scoring-details" :open="Boolean(item.ss || item.sm)">
                <summary><b>Barème de la section</b><span v-if="item.ss || item.sm" class="badge" style="margin-left: 8px">Réglé</span></summary>
                <p class="hint" style="margin: 4px 0 12px">Facultatif : s'applique aux questions qui suivent cette section, en plus du barème de l'épreuve. <a :href="helpUrl">Tous les réglages</a></p>
                <div class="field">
                    <label for="item-section-scoring-single">Questions à une seule réponse</label>
                    <input id="item-section-scoring-single" v-model="item.ss" type="text" class="code" spellcheck="false" autocomplete="off" aria-describedby="item-section-scoring-single-hint" @input="editor.touch()">
                    <p id="item-section-scoring-single-hint" class="hint">Par exemple juste=2, faux=-1.</p>
                </div>
                <div class="field">
                    <label for="item-section-scoring-multiple">Questions à plusieurs réponses</label>
                    <input id="item-section-scoring-multiple" v-model="item.sm" type="text" class="code" spellcheck="false" autocomplete="off" aria-describedby="item-section-scoring-multiple-hint" @input="editor.touch()">
                    <p id="item-section-scoring-multiple-hint" class="hint">Par exemple retrait=3 ou toutourien=2.</p>
                </div>
            </details>
        </template>

        <!-- Texte commun -->
        <template v-else-if="item.k === 'grp'">
            <h2 style="margin-bottom: 14px">Texte commun</h2>
            <div class="field">
                <label for="item-group-title">Titre (facultatif)</label>
                <input id="item-group-title" v-model="item.t" type="text" @input="editor.touch()">
            </div>
            <div class="field">
                <label for="item-group-text">Texte, document ou consigne</label>
                <textarea id="item-group-text" v-model="item.x" style="min-height: 140px" aria-describedby="item-group-hint" @input="editor.touch()"></textarea>
                <p id="item-group-hint" class="hint">Imprimé une seule fois, juste avant ses questions. Le groupe reste d'un seul bloc au mélange. Code entre deux lignes <code>```</code>, comme dans un énoncé.</p>
                <p v-for="problem in imageProblems([item.x], images.names)" :key="problem" class="field-error">Texte : {{ problem }}.</p>
            </div>
            <ImageInsert :targets="groupTargets" />
            <button class="btn btn--sm" type="button" style="margin-bottom: 16px" @click="addGroupQuestion">+ Question rattachée à ce texte</button>
        </template>

        <!-- Annexe -->
        <template v-else-if="item.k === 'ann'">
            <h2 style="margin-bottom: 14px">Annexe {{ letters[item.id] }}</h2>
            <p class="hint" style="margin-top: -6px">Imprimée à la fin de chaque copie, sur une page à part, après les questions. Les annexes sont lettrées A, B, C… dans l'ordre du sujet.</p>
            <div class="field">
                <label for="item-appendix-title">Titre (facultatif)</label>
                <input id="item-appendix-title" v-model="item.t" type="text" @input="editor.touch()">
            </div>
            <div class="field">
                <label for="item-appendix-key">Clé de renvoi</label>
                <input id="item-appendix-key" :value="item.id" type="text" class="code" spellcheck="false" autocomplete="off" aria-describedby="item-appendix-key-hint" @change="renameKey">
                <p id="item-appendix-key-hint" class="hint">Dans une question, <code>[annexe:{{ item.id }}]</code> s'imprime « annexe {{ letters[item.id] }} ». Minuscules, chiffres et tirets ; si vous la changez, les renvois suivent.</p>
            </div>
            <div class="field">
                <label for="item-appendix-text">Contenu</label>
                <textarea id="item-appendix-text" v-model="item.x" style="min-height: 160px" aria-describedby="item-appendix-hint" @input="editor.touch()"></textarea>
                <p id="item-appendix-hint" class="hint">Document, tableau, programme, extrait de code entre deux lignes <code>```</code>, formules entre $…$.</p>
                <p v-for="problem in imageProblems([item.t, item.x], images.names)" :key="problem" class="field-error">{{ capitalize(problem) }}.</p>
            </div>
            <ImageInsert :targets="groupTargets" />
        </template>

        <!-- Question -->
        <template v-else>
            <h2 style="margin-bottom: 14px">Question {{ questionNumber(editor.state.items, editor.state.selected) }}</h2>

            <label v-if="parentGroup >= 0" class="option" style="margin-bottom: 16px">
                <input v-model="item.g" type="checkbox" @change="editor.touch()">
                <span>
                    <b>Rattachée au texte commun « {{ editor.state.items[parentGroup].t || 'sans titre' }} »</b>
                    <span class="option__desc">Elle sera imprimée sous ce texte.</span>
                </span>
            </label>

            <div class="field">
                <label for="item-statement">Énoncé</label>
                <textarea id="item-statement" v-model="item.e" aria-describedby="item-statement-hint" @input="editor.touch()"></textarea>
                <p id="item-statement-hint" class="hint">Formules entre $…$, par exemple $x^2$. Gras entre <code>**…**</code>, italique entre <code>*…*</code>. Code dans la phrase entre accents graves, <code>`x = 1`</code> ; bloc de code entre deux lignes <code>```</code>, la première peut donner le langage : <code>```python</code>.</p>
                <p v-for="problem in [...imageProblems(itemTexts(item), images.names), ...referenceProblems(itemTexts(item), letters)]" :key="problem" class="field-error">{{ capitalize(problem) }}.</p>
            </div>

            <div class="row" style="align-items: flex-start; gap: 16px">
                <fieldset style="flex: 1 1 260px">
                    <legend>Type de question</legend>
                    <label v-for="t in TYPES" :key="t.value" class="option">
                        <input type="radio" name="item-type" :value="t.value" :checked="item.ty === t.value" @change="editor.setType(t.value)">
                        <span><b>{{ t.label }}</b><span v-if="t.desc" class="option__desc">{{ t.desc }}</span></span>
                    </label>
                </fieldset>
                <div style="flex: 0 1 130px">
                    <div class="field">
                        <label for="item-points">Points</label>
                        <input id="item-points" v-model.number="item.p" type="number" min="0" step="0.5" @input="editor.touch()">
                    </div>
                </div>
            </div>

            <fieldset v-if="item.ty === 'o'" class="answer-lines">
                <legend>Zone de réponse sur la copie</legend>
                <div class="answer-lines__fields">
                    <div class="field">
                        <label for="item-lines">Nombre de lignes</label>
                        <input id="item-lines" v-model.number="item.l" type="number" min="1" :max="ANSWER_LINES.maxCount" step="1" inputmode="numeric" @input="editor.touch()">
                    </div>
                    <div class="field">
                        <label for="item-line-height">Hauteur d'une ligne (mm)</label>
                        <input
                            id="item-line-height"
                            v-model.number="item.lh"
                            type="number"
                            :min="ANSWER_LINES.minHeight"
                            :max="ANSWER_LINES.maxHeight"
                            step="0.5"
                            inputmode="decimal"
                            :placeholder="frNumber(ANSWER_LINES.height)"
                            aria-describedby="item-line-height-hint"
                            @input="editor.touch()"
                        >
                        <p id="item-line-height-hint" class="hint">Vide : {{ frNumber(ANSWER_LINES.height) }} mm, l'interligne d'un cahier. Entre {{ frNumber(ANSWER_LINES.minHeight) }} et {{ frNumber(ANSWER_LINES.maxHeight) }} mm.</p>
                    </div>
                </div>
                <fieldset class="answer-lines__style">
                    <legend>Dans le cadre</legend>
                    <label class="option">
                        <input type="radio" name="item-dots" :checked="lines.dots" @change="setDots(true)">
                        <span><b>Lignes pointillées</b><span class="option__desc">Guident l'écriture, comme dans AMC.</span></span>
                    </label>
                    <label class="option">
                        <input type="radio" name="item-dots" :checked="!lines.dots" @change="setDots(false)">
                        <span><b>Cadre vide</b><span class="option__desc">Pour un schéma, un calcul ou un tableau.</span></span>
                    </label>
                </fieldset>
                <p class="hint" aria-live="polite">Cadre de {{ frNumber(lines.count * lines.height / 10) }} cm de haut sur la copie.</p>
            </fieldset>

            <div v-if="item.ty === 'o'" class="alert alert--info">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10" fill="none" stroke="currentColor" stroke-width="2" /><path d="M12 11v6M12 7.5v.5" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" /></svg>
                <p>Vous corrigez sur papier en cochant la note dans la zone « Réservé à l'enseignant » ({{ gradingSteps(item.p).map(frNumber).join(', ') }}), avant de scanner.</p>
            </div>

            <fieldset v-else>
                <legend>Réponses</legend>
                <ul style="list-style: none; padding: 0; margin: 0">
                    <li v-for="(answer, j) in item.a" :key="j" class="answer">
                        <span class="answer__letter" aria-hidden="true">{{ LETTERS[j] }}</span>
                        <label class="answer__correct">
                            <input
                                :type="item.ty === 'm' ? 'checkbox' : 'radio'"
                                name="item-correct"
                                :checked="answer.ok"
                                @change="(e) => editor.setCorrect(j, e.target.checked)"
                            >Juste<span class="sr-only"> : réponse {{ LETTERS[j] }}</span>
                        </label>
                        <input v-model="answer.t" type="text" class="answer-text" :aria-label="`Texte de la réponse ${LETTERS[j]}`" @input="editor.touch()">
                        <span class="answer__actions">
                            <button class="btn" type="button" :disabled="j === 0" :aria-label="`Monter la réponse ${LETTERS[j]}`" @click="moveAnswer(j, -1)">↑</button>
                            <button class="btn" type="button" :disabled="j === item.a.length - 1" :aria-label="`Descendre la réponse ${LETTERS[j]}`" @click="moveAnswer(j, 1)">↓</button>
                            <button class="btn" type="button" :aria-label="`Supprimer la réponse ${LETTERS[j]}`" @click="removeAnswer(j)">✕</button>
                        </span>
                    </li>
                </ul>
                <button v-if="item.a.length < LETTERS.length" ref="addAnswerButton" class="btn btn--sm" type="button" @click="addAnswer">+ Ajouter une réponse</button>
                <p v-else class="hint">{{ LETTERS.length }} réponses au plus, de A à {{ LETTERS.at(-1) }}.</p>
                <p v-if="!item.a.some((a) => a.ok)" class="field-error" style="margin-top: 8px">Cochez au moins une bonne réponse.</p>
                <label class="option" style="margin-top: 12px">
                    <input v-model="item.o" type="checkbox" aria-describedby="item-answers-order-hint" @change="editor.touch()">
                    <span>
                        <b>Garder les réponses dans cet ordre</b>
                        <span id="item-answers-order-hint" class="option__desc">Même si l'épreuve mélange les réponses. Utile pour une échelle (0 à 4) ou « aucune de ces réponses ».</span>
                    </span>
                </label>
            </fieldset>

            <ImageInsert :key="`image-${editor.state.selected}`" :targets="questionTargets" />

            <div v-if="appendixChoices.length" class="panel appendix-ref">
                <div class="field">
                    <label for="item-appendix-ref">Renvoyer à une annexe</label>
                    <div class="row">
                        <select id="item-appendix-ref" v-model="refKey" aria-describedby="item-appendix-ref-hint">
                            <option v-for="choice in appendixChoices" :key="choice.id" :value="choice.id">{{ choice.label }}</option>
                        </select>
                        <button class="btn btn--sm" type="button" @click="insertRef">Ajouter « voir annexe » à l'énoncé</button>
                    </div>
                    <p id="item-appendix-ref-hint" class="hint">Ajoute <code>(voir [annexe:clé])</code> en fin d'énoncé, imprimé « (voir annexe A) ». Vous pouvez aussi l'écrire où vous voulez dans le texte.</p>
                </div>
            </div>

            <ScoringDetails :key="editor.state.selected" :item="item" :section="sectionOf(editor.state.items, editor.state.selected)" />
        </template>

        <div v-if="item" class="item-actions">
            <span class="row" style="gap: 6px">
                <button ref="upButton" class="btn btn--sm" type="button" @click="move(-1)">↑ Monter</button>
                <button ref="downButton" class="btn btn--sm" type="button" @click="move(1)">↓ Descendre</button>
                <button class="btn btn--sm" type="button" @click="duplicate">Dupliquer</button>
            </span>
            <button class="btn btn--sm btn--danger" type="button" @click="$emit('removed', editor.remove())">Supprimer</button>
        </div>
    </form>
</template>

<script setup>
import { computed, inject, nextTick, ref, watchEffect } from 'vue';
import { EDITOR_KEY } from '../lib/editorStore.js';
import { appendTo } from '../lib/images.js';
import { ANSWER_LINES, LETTERS, answerLines, appendixLetters, frNumber, gradingSteps, groupOf, imageProblems, itemTexts, questionNumber, referenceProblems } from '../lib/subject.js';
import { sectionOf } from '../lib/scoring.js';
import ImageInsert from './ImageInsert.vue';
import ScoringDetails from './ScoringDetails.vue';

defineEmits(['removed']);

const TYPES = [
    { value: 'u', label: 'Une seule bonne réponse' },
    { value: 'm', label: 'Plusieurs bonnes réponses' },
    { value: 'o', label: 'Réponse rédigée', desc: 'Corrigée à la main sur la copie, dans une zone de notation lue au scan.' },
];

const editor = inject(EDITOR_KEY);
const helpUrl = inject('helpUrl', '/aide#bareme-detaille');
const item = computed(() => editor.current());
/* Lignes de réponse d'une question rédigée, valeurs par défaut comprises */
const lines = computed(() => answerLines(item.value));
const setDots = (dots) => {
    item.value.d = dots;
    editor.touch();
};
const parentGroup = computed(() => groupOf(editor.state.items, editor.state.selected - 1));
const images = inject('images', { uploadUrl: '', csrfToken: '', names: [] });
const capitalize = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/* Où placer une image envoyée : énoncé (sur sa ligne) ou réponse (à la suite) */
const questionTargets = computed(() => {
    const x = item.value;
    const insertInto = (apply) => (markup) => {
        apply(markup);
        editor.touch();
    };
    return [
        { label: 'Énoncé', insert: insertInto((m) => { x.e = appendTo(x.e, m); }) },
        ...(x.ty === 'o' ? [] : x.a.map((answer, j) => ({ label: `Réponse ${LETTERS[j]}`, insert: insertInto((m) => { answer.t = appendTo(answer.t, m, false); }) }))),
    ];
});
const letters = computed(() => appendixLetters(editor.state.items));
const appendixChoices = computed(() => editor.state.items.filter((x) => x.k === 'ann').map((x) => ({ id: x.id, label: `Annexe ${letters.value[x.id]}${x.t ? ` · ${x.t}` : ''}` })));
const refKey = ref('');
watchEffect(() => {
    if (!appendixChoices.value.some((c) => c.id === refKey.value)) refKey.value = appendixChoices.value[0]?.id ?? '';
});
const insertRef = () => {
    const key = appendixChoices.value.some((c) => c.id === refKey.value) ? refKey.value : appendixChoices.value[0]?.id;
    if (!key) return;
    item.value.e = appendTo(item.value.e, `(voir [annexe:${key}])`, false);
    editor.touch();
    editor.announce(`Renvoi à l'annexe ${letters.value[key]} ajouté à l'énoncé`);
};
const renameKey = (event) => {
    event.target.value = editor.renameAppendix(item.value, event.target.value);
};
const groupTargets = computed(() => [{ label: 'Texte', insert: (m) => { item.value.x = appendTo(item.value.x, m); editor.touch(); } }]);

const form = ref(null);
const upButton = ref(null);
const downButton = ref(null);
const addAnswerButton = ref(null);

/* Après chaque action, le focus reste sur un élément utile (jamais perdu sur <body>). */
const focusSelector = async (selector) => {
    await nextTick();
    form.value?.querySelector(selector)?.focus();
};

const move = async (delta) => {
    editor.move(delta);
    await nextTick();
    (delta < 0 ? upButton : downButton).value?.focus();
};

const duplicate = () => {
    editor.duplicate();
    focusSelector('input[type=text], textarea');
};

const addGroupQuestion = () => {
    editor.addGroupQuestion();
    focusSelector('#item-statement');
};

const addAnswer = () => {
    editor.addAnswer();
    nextTick(() => [...form.value.querySelectorAll('.answer-text')].pop()?.focus());
};

const moveAnswer = (j, delta) => {
    editor.moveAnswer(j, delta);
    const target = j + delta;
    nextTick(() => {
        const preferred = form.value.querySelector(`[aria-label="${delta < 0 ? 'Monter' : 'Descendre'} la réponse ${LETTERS[target]}"]`);
        const fallback = form.value.querySelector(`[aria-label="${delta < 0 ? 'Descendre' : 'Monter'} la réponse ${LETTERS[target]}"]`);
        (preferred && !preferred.disabled ? preferred : fallback)?.focus();
    });
};

const removeAnswer = (j) => {
    editor.removeAnswer(j);
    nextTick(() => addAnswerButton.value?.focus());
};

defineExpose({ focusFirstField: () => focusSelector('input[type=text], textarea') });
</script>
