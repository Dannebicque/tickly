<template>
    <div
        class="paper"
        :class="{ 'paper--big': layout.big }"
        :role="interactive ? 'region' : 'img'"
        :aria-label="ariaLabel"
    >
        <span class="paper__corner paper__corner--a"></span>
        <span class="paper__corner paper__corner--b"></span>
        <span class="paper__corner paper__corner--c"></span>
        <span class="paper__corner paper__corner--d"></span>
        <div class="paper__head">
            <span>{{ examTitle }}</span>
            <span>{{ annotated ? 'Inès Benali · Copie 0017' : 'Copie 0001' }} · page 1/2</span>
        </div>

        <p v-if="head && layout.separate" class="paper__sheet-note">
            <b>Sujet</b> : les élèves répondent sur la feuille réponse, imprimée à la fin de chaque copie avec l'identification et les cases.
        </p>

        <div v-if="annotated" class="paper__total">Note : 13,25 / 20 <small>(6 points sur 9)</small></div>

        <div v-if="head && !layout.separate" class="paper__id">
            <div>
                <div style="margin-bottom: 3px">N° étudiant</div>
                <div class="paper__id-grid" :style="{ gridTemplateColumns: `repeat(${digits}, auto)` }">
                    <span v-for="k in digits * 10" :key="k">{{ Math.floor((k - 1) / digits) }}</span>
                </div>
            </div>
            <div>
                <div class="paper__name">Nom et prénom</div>
                <svg width="52" height="52" viewBox="0 0 13 13" style="margin-top: 6px" aria-hidden="true" v-html="qrSvg"></svg>
            </div>
        </div>

        <template v-for="(item, i) in items" :key="i">
            <div v-if="item.k === 'sec'" :class="{ 'is-selected': i === selected }">
                <div v-if="item.t || !item.x" class="paper__section" v-html="html(item.t || 'Section sans titre')"></div>
                <div v-if="item.x" class="paper__section-intro" v-html="html(item.x)"></div>
            </div>

            <div v-else-if="item.k === 'grp'" class="paper__group" :class="{ 'is-selected': i === selected }">
                <div class="paper__group-head">{{ groupHead(i) }}</div>
                <div v-html="html(item.x)"></div>
            </div>

            <div v-else-if="item.k === 'q'" class="paper__q" :class="{ 'paper__q--grouped': item.g, 'is-selected': i === selected }">
                <div class="paper__q-head">
                    <b>Question {{ questionNumber(items, i) }}</b>
                    <span v-if="layout.showPoints" class="paper__points">{{ pointsLabel(item.p) }}</span>
                    <span v-if="item.ty === 'm'" class="paper__multi">
                        <svg width="9" height="9" viewBox="0 0 10 10" aria-hidden="true"><path d="M5 0l5 5-5 5-5-5z" /></svg>
                        plusieurs réponses possibles
                    </span>
                    <span v-if="annotated" class="paper__score">{{ frNumber(scoreOf(item, i)) }} / {{ frNumber(item.p) }}</span>
                </div>
                <div v-html="html(item.e)"></div>

                <p v-if="item.ty === 'o' && layout.separate" class="paper__sheet-hint">Répondez dans le cadre prévu sur la feuille réponse.</p>
                <template v-else-if="item.ty === 'o'">
                    <div class="paper__lines">
                        <span v-if="annotated" class="handwriting" style="position: absolute; top: 2px; left: 4px; font-size: 15px">f'(x)=3(x−1)(x+1) … croissante, décroissante sur [−1 ; 1] …</span>
                        <div v-for="n in Math.max(1, item.l || 4)" :key="n" class="paper__line"></div>
                    </div>
                    <div class="paper__grading">
                        <span class="paper__grading-label">Réservé au correcteur</span>
                        <span v-for="v in gradingSteps(item.p)" :key="v" class="paper__grading-value">
                            <span class="paper__box" :class="{ 'is-filled': annotated && v === marked(i) }"></span>{{ frNumber(v) }}
                        </span>
                    </div>
                </template>

                <ul v-else class="paper__answers">
                    <li v-for="(answer, j) in item.a" :key="j">
                        <span
                            v-if="!layout.separate"
                            class="paper__box"
                            :class="{
                                'is-filled': annotated && ticked(i).includes(j),
                                'is-expected': annotated && answer.ok,
                            }"
                        ></span>
                        <span class="paper__letter">{{ LETTERS[j] }}{{ layout.separate ? '.' : '' }}</span>
                        <span v-html="html(answer.t, true)"></span>
                        <span v-if="annotated && ticked(i).includes(j) && !answer.ok" class="paper__wrong">✗</span>
                    </li>
                </ul>
            </div>
        </template>

        <template v-if="appendices.length">
            <div class="paper__pagebreak">Page suivante</div>
            <div class="paper__section">Annexes</div>
            <div v-for="a in appendices" :key="a.i" class="paper__appendix" :class="{ 'is-selected': a.i === selected }">
                <div class="paper__appendix-head">Annexe {{ letters[a.item.id] }}<template v-if="a.item.t"> · <span v-html="html(a.item.t)"></span></template></div>
                <div v-html="html(a.item.x)"></div>
            </div>
        </template>
    </div>
</template>

<script setup>
/*
 * Aperçu de la copie imprimée, fidèle à templates/typst/copie.typ.
 * Utilisé comme îlot (Mise en page, Notes) et dans l'éditeur de questions.
 */
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue';
import { richToHtml } from '../lib/richText.js';
import { LETTERS, appendixLetters, frNumber, gradingSteps, groupRange, pointsLabel, questionNumber } from '../lib/subject.js';

const props = defineProps({
    items: { type: Array, required: true },
    examTitle: { type: String, default: '' },
    head: { type: Boolean, default: false },
    selected: { type: Number, default: null },
    annotated: { type: Boolean, default: false },
    interactive: { type: Boolean, default: false },
    listen: { type: Boolean, default: false },
    digits: { type: Number, default: 8 },
    /** Adresse des images de l'épreuve, suivie du nom de l'image ; vide : images remplacées par leur description */
    imageBase: { type: String, default: '' },
    /** Réglages enregistrés de l'épreuve (écran Mise en page), mis à jour ensuite par l'évènement tickly:layout-change */
    separate: { type: Boolean, default: false },
    big: { type: Boolean, default: false },
    showPoints: { type: Boolean, default: true },
});

const letters = computed(() => appendixLetters(props.items));
const appendices = computed(() => props.items.map((item, i) => ({ item, i })).filter((a) => a.item.k === 'ann'));
const html = (text, inline = false) => richToHtml(text, { inline, letters: letters.value, imageUrl: props.imageBase ? (name) => `${props.imageBase}/${name}` : null });

const layout = reactive({ big: props.big, showPoints: props.showPoints, separate: props.separate });

const onLayoutChange = (event) => Object.assign(layout, event.detail);
onMounted(() => props.listen && document.addEventListener('tickly:layout-change', onLayoutChange));
onBeforeUnmount(() => document.removeEventListener('tickly:layout-change', onLayoutChange));

const ariaLabel = computed(() => {
    if (props.annotated) {
        return "Aperçu d'une copie annotée : note 13,25 sur 20 en haut, réponses attendues entourées en vert, réponses fausses marquées d'une croix rouge, points par question dans la marge";
    }
    if (props.head && layout.separate) {
        return 'Aperçu de la première page du sujet : questions et réponses lettrées, sans cases ; les élèves répondent sur la feuille réponse imprimée à la fin de chaque copie';
    }
    if (props.head) {
        return `Aperçu de la première page : marqueurs aux coins, QR code, grille d'identifiant à ${props.digits} chiffres, nom et prénom, puis les questions avec leurs cases`;
    }
    return 'Aperçu de la copie imprimée';
});

const groupHead = (i) => {
    const [first, last] = groupRange(props.items, i);
    const range = first ? (last > first ? `Questions ${first} à ${last}` : `Question ${first}`) : '';
    const title = props.items[i].t || '';
    return [range, title].filter(Boolean).join(' · ');
};

// Copie annotée d'exemple : cases cochées par question (numéro → index des réponses) ou note de la question rédigée
const ANNOTATION = { 1: [0], 2: [1], 3: [0], 4: [0], 5: [0, 1], 6: 2 };
const ticked = (i) => {
    const value = ANNOTATION[questionNumber(props.items, i)];
    return Array.isArray(value) ? value : [];
};
const marked = (i) => {
    const value = ANNOTATION[questionNumber(props.items, i)];
    return typeof value === 'number' ? value : 0;
};
const scoreOf = (q, i) => {
    if (q.ty === 'o') return marked(i);
    const t = ticked(i);
    if (q.ty === 'u') return t.length === 1 && q.a[t[0]]?.ok ? q.p : 0;
    const right = q.a.filter((a, j) => a.ok === t.includes(j)).length;
    return Math.round((q.p * right) / q.a.length * 4) / 4;
};

// QR code décoratif (le vrai est généré par Typst)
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
