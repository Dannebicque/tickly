<template>
    <article class="block-read" :class="`block-read--${item.k}`" :aria-labelledby="`bloc-${uid}`" @click="onClick">
        <template v-if="item.k === 'sec'">
            <div class="block-read__head"><component :is="heading" :id="`bloc-${uid}`" v-html="render(item.t || 'Section sans titre', true)"></component><span v-if="problem" class="badge badge--warn"><WarningIcon />{{ problem }}</span><slot name="edit" /></div>
            <div v-if="item.x" class="serif" v-html="render(item.x)"></div>
        </template>
        <template v-else-if="item.k === 'q'">
            <div class="block-read__head">
                <component :is="heading" :id="`bloc-${uid}`">Question {{ number }}</component>
                <span class="block-read__meta">{{ TYPE_LABELS[item.ty].toLowerCase() }}, {{ pointsLabel(item.p) }}</span>
                <span v-if="problem" class="badge badge--warn"><WarningIcon />{{ problem }}</span>
                <slot name="edit" />
            </div>
            <div class="block-read__statement serif" v-html="render(item.e || 'Énoncé à écrire')"></div>
            <p v-if="item.ty === 'o'" class="block-read__open note">Cadre de {{ lines.count }} lignes sur la copie, corrigé à la main</p>
            <ol v-else class="block-read__answers serif" :style="{ '--cols': answerColumns(item.a.map((x) => x.t)) }">
                <li v-for="(x, j) in item.a" :key="j" :class="{ 'is-ok': x.ok }">
                    <span class="block-read__letter" aria-hidden="true">{{ LETTERS[j] }}</span>
                    <span v-html="render(x.t || 'Réponse vide', true)"></span>
                    <template v-if="x.ok"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5 9-10" fill="none" stroke="currentColor" stroke-width="3.4" /></svg><span class="sr-only"> (bonne réponse)</span></template>
                </li>
            </ol>
        </template>
        <template v-else>
            <div class="block-read__head"><component :is="heading" :id="`bloc-${uid}`">{{ item.k === 'grp' ? `Texte commun${range}` : `Annexe ${letters[item.id]}` }}<template v-if="item.t"> · {{ item.t }}</template></component><span v-if="problem" class="badge badge--warn"><WarningIcon />{{ problem }}</span><slot name="edit" /></div>
            <div class="serif" v-html="render(item.x || 'Texte à écrire')"></div>
        </template>
    </article>
</template>

<script setup>
import { computed, h, useId } from 'vue';
import { LETTERS, TYPE_LABELS, answerColumns, answerLines, appendixLetters, groupRange, headingLevel, pointsLabel, questionNumber } from '../lib/subject.js';

/*
 * Un élément du sujet, tel qu'on le lit : énoncé, réponses, bonne réponse signalée en toutes lettres.
 * Le bouton « Modifier » est donné par l'éditeur (emplacement edit).
 */
const props = defineProps({
    items: { type: Array, required: true },
    index: { type: Number, required: true },
    /** Ce qui manque à cet élément (incompleteReason) ; vide si rien */
    problem: { type: String, default: '' },
    /** Texte du sujet → HTML sûr : (texte, surUneLigne) */
    render: { type: Function, required: true },
});
const emit = defineEmits(['open']);
const uid = useId();
const WarningIcon = () => h('svg', { width: 14, height: 14, viewBox: '0 0 24 24', 'aria-hidden': 'true', innerHTML: '<path d="M12 3L2 21h20z M12 10v5 M12 17.5v.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round"/>' });
const item = computed(() => props.items[props.index]);
const heading = computed(() => headingLevel(props.items, props.index));
const letters = computed(() => appendixLetters(props.items));
const number = computed(() => questionNumber(props.items, props.index));
const lines = computed(() => answerLines(item.value));
const range = computed(() => { const [a, b] = groupRange(props.items, props.index); return a ? (b > a ? `, questions ${a} à ${b}` : `, question ${a}`) : ''; });
/* Raccourci à la souris seulement ; au clavier, le bouton « Modifier » fait la même chose */
const onClick = (e) => { if (!e.target.closest('button, a') && !String(window.getSelection())) emit('open'); };
</script>
