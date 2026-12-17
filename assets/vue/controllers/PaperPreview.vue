<template>
    <div
        class="paper paper--copy"
        :class="{ 'paper--big': layout.big }"
        :style="styleVars"
        :role="interactive ? 'region' : 'img'"
        :aria-label="ariaLabel"
    >
        <!-- Haut de page : comme le fond de page de epreuve.typ (repères, QR, titre, copie et page) -->
        <template v-if="readPage">
            <span v-for="(bits, id) in ARUCO" :key="id" class="copy-marker" :class="`copy-marker--${id}`" aria-hidden="true">
                <svg viewBox="0 0 6 6"><rect v-for="(cell, c) in markerCells(bits)" :key="c" :x="cell.x" :y="cell.y" width="1.02" height="1.02" /></svg>
            </span>
        </template>
        <div class="copy-run">
            <span class="copy-run__title"><b>{{ examTitle }}</b><template v-if="examDate"> · {{ examDate }}</template></span>
            <span class="copy-run__info">Copie {{ COPY }}<br>Page 1<br>{{ examCode }}</span>
            <svg v-if="readPage" class="copy-run__qr" viewBox="0 0 13 13" aria-hidden="true" v-html="qrSvg"></svg>
        </div>

        <div class="copy-title">
            <div class="copy-title__main">{{ examTitle || 'Épreuve sans titre' }}</div>
            <div class="copy-title__sub">{{ subtitle }}</div>
        </div>

        <template v-if="head && !layout.separate">
            <CopyIdentification :digits="digits" />
            <CopyInstructions :has-multiple="hasMultiple" :rules="activeRules" :multiple-label="words.multiple" />
        </template>

        <template v-for="(item, i) in items" :key="i">
            <div v-if="item.k === 'sec'" class="copy-section" :class="{ 'is-selected': i === selected }">
                <div v-if="item.t" class="copy-section__title" v-html="html(item.t)"></div>
                <div v-if="item.x" class="copy-section__intro" v-html="html(item.x)"></div>
                <div v-if="!item.t && !item.x" class="copy-section__title copy-section__title--empty">Section sans titre</div>
            </div>

            <div v-else-if="item.k === 'grp'" class="copy-shared" :class="{ 'is-selected': i === selected }">
                <div v-if="groupHead(i)" class="copy-shared__head" v-html="groupHead(i)"></div>
                <div v-html="html(item.x)"></div>
            </div>

            <div v-else-if="item.k === 'q'" class="copy-q" :class="{ 'is-selected': i === selected }">
                <div class="copy-q__head">
                    <span>
                        <b class="copy-q__number">Question {{ questionNumber(items, i) }}</b>
                        <span v-if="item.ty === 'm'" class="copy-tag copy-tag--strong">◆ {{ words.multiple }}</span>
                        <span v-else class="copy-tag">{{ item.ty === 'o' ? words.open : words.single }}</span>
                    </span>
                    <span v-if="layout.showPoints" class="copy-q__points">{{ pointsLabel(item.p) }}</span>
                </div>
                <div class="copy-q__statement" v-html="html(item.e)"></div>

                <p v-if="item.ty === 'o' && layout.separate" class="copy-note">{{ words.openOnSheet }}</p>
                <CopyAnswerArea v-else-if="item.ty === 'o'" :question="item" :reserved="words.reserved" />

                <div v-else class="copy-choices" :data-cols="answerColumns(item.a.map((a) => a.t))" :style="{ gridTemplateColumns: `repeat(${answerColumns(item.a.map((a) => a.t))}, auto)` }">
                    <span v-for="(answer, j) in item.a" :key="j" class="copy-choice">
                        <span v-if="!layout.separate" class="copy-box"></span>
                        <b class="copy-choice__letter">{{ LETTERS[j] }}{{ layout.separate ? '.' : '' }}</b>
                        <span v-html="html(answer.t, true)"></span>
                    </span>
                </div>
            </div>
        </template>

        <template v-if="appendices.length">
            <div class="copy-pagebreak" aria-hidden="true">Page suivante</div>
            <div class="copy-appendices-title">{{ words.appendices }}</div>
            <div v-for="a in appendices" :key="a.i" class="copy-appendix" :class="{ 'is-selected': a.i === selected }">
                <div class="copy-appendix__head">Annexe {{ letters[a.item.id] }}<template v-if="a.item.t"> · <span v-html="html(a.item.t)"></span></template></div>
                <div v-html="html(a.item.x)"></div>
            </div>
        </template>

        <p class="copy-end">— {{ layout.separate ? words.end : `${words.end} ${words.endCheck}` }} —</p>

        <div class="copy-foot">
            <span>{{ readPage ? words.footerRead : words.footerSubject }}</span>
            <b>Page 1</b>
            <span>Copie n° {{ COPY }}</span>
        </div>

        <!-- Feuille réponse séparée : imprimée après le sujet, sur une page impaire -->
        <template v-if="layout.separate && head">
            <div class="copy-pagebreak" aria-hidden="true">Feuille réponse, sur une nouvelle feuille</div>
            <div class="copy-title">
                <div class="copy-title__main">{{ examTitle || 'Épreuve sans titre' }}</div>
                <div class="copy-title__sub">Feuille réponse · Copie n° {{ COPY }}</div>
            </div>
            <CopyIdentification :digits="digits" />
            <CopyInstructions :has-multiple="hasMultiple" :rules="activeRules" :multiple-label="words.multiple" />
            <template v-if="closedQuestions.length">
                <div class="copy-sheet__title">Réponses aux questions à cocher</div>
                <div class="copy-sheet" :class="{ 'copy-sheet--one': layout.big }">
                    <div v-for="q in closedQuestions" :key="q.i" class="copy-sheet__row">
                        <b class="copy-sheet__number">{{ q.n }}</b>
                        <span class="copy-sheet__boxes">
                            <span v-for="(answer, j) in q.item.a" :key="j" class="copy-box copy-box--letter">{{ LETTERS[j] }}</span>
                            <b v-if="q.item.ty === 'm'">◆</b>
                        </span>
                    </div>
                </div>
            </template>
            <div v-for="q in openQuestions" :key="q.i" class="copy-q">
                <div class="copy-q__head">
                    <span><b class="copy-q__number">Question {{ q.n }}</b> <span class="copy-tag">{{ words.open }}</span></span>
                    <span v-if="layout.showPoints" class="copy-q__points">{{ pointsLabel(q.item.p) }}</span>
                </div>
                <CopyAnswerArea :question="q.item" :reserved="words.reserved" />
            </div>
        </template>
    </div>
</template>

<script setup>
/*
 * Aperçu de la copie imprimée, fidèle à templates/typst/epreuve.typ :
 * mêmes éléments, mêmes libellés, mêmes proportions. Tailles, longueurs et libellés viennent de
 * templates/typst/rendu.json, lu aussi par Typst. L'aperçu suit l'ordre du sujet (sans mélange) et
 * ne coupe pas les pages ; la coupure des lignes dépend de la largeur de l'écran.
 * Utilisé comme îlot (Mise en page) et dans l'éditeur de questions.
 */
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue';
import rendering from '../../../templates/typst/rendu.json';
import CopyAnswerArea from '../components/CopyAnswerArea.vue';
import CopyIdentification from '../components/CopyIdentification.vue';
import CopyInstructions from '../components/CopyInstructions.vue';
import { escapeHtml } from '../lib/math.js';
import { richToHtml } from '../lib/richText.js';
import { LETTERS, answerColumns, appendixLetters, frNumber, groupRange, pointsLabel, questionNumber, totalPoints } from '../lib/subject.js';

const props = defineProps({
    items: { type: Array, required: true },
    examTitle: { type: String, default: '' },
    /** Date de l'épreuve, déjà écrite en français (« 12 décembre 2026 ») */
    examDate: { type: String, default: '' },
    /** Code de l'épreuve imprimé en haut à droite (« E12 ») */
    examCode: { type: String, default: '' },
    /** Identification, consignes et feuille réponse séparée */
    head: { type: Boolean, default: true },
    selected: { type: Number, default: null },
    interactive: { type: Boolean, default: false },
    listen: { type: Boolean, default: false },
    digits: { type: Number, default: 8 },
    /** Consignes sur le barème par type de question (u, m), comme sur la copie */
    rules: { type: Object, default: () => ({}) },
    /** Adresse des images de l'épreuve, suivie du nom de l'image ; vide : images remplacées par leur description */
    imageBase: { type: String, default: '' },
    /** Réglages enregistrés de l'épreuve (écran Mise en page), mis à jour ensuite par l'évènement tickly:layout-change */
    separate: { type: Boolean, default: false },
    big: { type: Boolean, default: false },
    showPoints: { type: Boolean, default: true },
});

const COPY = '0001';
const words = rendering.labels;

/* Tailles (pt), longueurs (mm) et traits (pt) de rendu.json en variables CSS : paper.css les convertit */
const styleVars = computed(() => {
    const vars = {};
    for (const [group, prefix] of [['text', 'fs'], ['length', 'len'], ['stroke', 'stroke']]) {
        for (const [key, value] of Object.entries(rendering[group])) vars[`--${prefix}-${key}`] = value;
    }
    vars['--k'] = layout.big ? rendering.text.large : 1;
    return vars;
});

const letters = computed(() => appendixLetters(props.items));
const appendices = computed(() => props.items.map((item, i) => ({ item, i })).filter((a) => a.item.k === 'ann'));
const html = (text, inline = false) => richToHtml(text, { inline, letters: letters.value, imageUrl: props.imageBase ? (name) => `${props.imageBase}/${name}` : null });

const layout = reactive({ big: props.big, showPoints: props.showPoints, separate: props.separate });
const onLayoutChange = (event) => Object.assign(layout, event.detail);
onMounted(() => props.listen && document.addEventListener('tickly:layout-change', onLayoutChange));
onBeforeUnmount(() => document.removeEventListener('tickly:layout-change', onLayoutChange));

/* Page lue par la machine : repères et QR. Le sujet seul (feuille réponse séparée) n'en a pas. */
const readPage = computed(() => !layout.separate);

const numbered = computed(() => props.items.map((item, i) => ({ item, i, n: questionNumber(props.items, i) })).filter((q) => q.item.k === 'q'));
const closedQuestions = computed(() => numbered.value.filter((q) => q.item.ty !== 'o'));
const openQuestions = computed(() => numbered.value.filter((q) => q.item.ty === 'o'));
const hasMultiple = computed(() => numbered.value.some((q) => q.item.ty === 'm'));
const activeRules = computed(() => ['u', 'm']
    .filter((type) => props.rules[type] && numbered.value.some((q) => q.item.ty === type))
    .map((type) => props.rules[type]));

const subtitle = computed(() => {
    const count = `${numbered.value.length} question${numbered.value.length > 1 ? 's' : ''}`;
    const points = `${frNumber(totalPoints(props.items))} points`;
    if (layout.separate) return `Sujet · Copie n° ${COPY} · ${count}${layout.showPoints ? `, ${points}` : ''}`;
    return [props.examDate, count, layout.showPoints ? points : ''].filter(Boolean).join(' · ');
});

/* « Questions 4 à 6 · Titre » en tête d'un texte commun, comme CopyBuilder::questionRange() */
const groupHead = (i) => {
    const [first, last] = groupRange(props.items, i);
    const range = first ? (last > first ? `Questions ${first} à ${last}` : `Question ${first}`) : '';
    return [range && escapeHtml(range), props.items[i].t ? html(props.items[i].t) : ''].filter(Boolean).join(' · ');
};

const ariaLabel = computed(() => {
    if (layout.separate) {
        return "Aperçu de la copie : le sujet avec ses questions et réponses lettrées, sans cases, puis la feuille réponse avec l'identification et les cases à cocher";
    }
    return `Aperçu de la copie : repères aux coins et QR code, titre, cadre d'identification avec numéro étudiant à ${props.digits} chiffres, consignes, puis les questions avec leurs cases`;
});

/* Repères ArUco 4×4, ids 0 à 3 : mêmes motifs que epreuve.typ (0 = noir) */
const ARUCO = [
    ['000000', '010110', '001010', '000110', '000100', '000000'],
    ['000000', '000000', '011110', '010010', '010100', '000000'],
    ['000000', '000110', '000110', '000100', '011010', '000000'],
    ['000000', '010010', '010010', '001000', '001100', '000000'],
];
const markerCells = (bits) => bits.flatMap((row, y) => [...row].map((b, x) => (b === '0' ? { x, y } : null))).filter(Boolean);

// QR code décoratif (le vrai est généré pour chaque page de chaque copie)
const qrSvg = (() => {
    let seed = 7;
    const random = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
    let out = '';
    for (let y = 0; y < 13; y++) {
        for (let x = 0; x < 13; x++) {
            const finder = (x < 4 && y < 4) || (x > 8 && y < 4) || (x < 4 && y > 8);
            const on = finder
                ? ((x % 4 === 0 || y % 4 === 0) && x % 4 !== 3 && y % 4 !== 3) || ((x % 4 === 1 || x % 4 === 2) && (y % 4 === 1 || y % 4 === 2))
                : random() > 0.5;
            if (on) out += `<rect x="${x}" y="${y}" width="1" height="1"/>`;
        }
    }
    return out;
})();
</script>
