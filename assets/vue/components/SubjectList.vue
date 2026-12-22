<template>
    <ol class="subject-list" aria-label="Éléments du sujet">
        <li v-for="(x, i) in items" :key="i" :class="[`subject-list--${x.k}`, { 'is-grouped': x.k === 'q' && x.g }]">
            <button type="button" :aria-current="i === selected ? 'true' : undefined" @click="$emit('pick', i)">
                <span v-if="x.k === 'q'" class="subject-list__num"><span class="sr-only">Question </span>{{ questionNumber(items, i) }}</span>
                <span v-if="x.k !== 'q'" class="sr-only">{{ { sec: 'Section', grp: 'Texte commun', ann: 'Annexe' }[x.k] }} : </span>
                <span class="subject-list__text" v-html="x.k === 'q' ? richSummaryHtml(x.e || 'Nouvelle question') : escapeHtml(x.t || { sec: 'Section sans titre', grp: 'Texte commun', ann: 'Annexe sans titre' }[x.k])"></span>
                <span v-if="problems[i]" class="subject-list__warn"><svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3L2 21h20z M12 10v5 M12 17.5v.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" /></svg><span class="sr-only">, à compléter : {{ problems[i].toLowerCase() }}</span></span>
            </button>
        </li>
    </ol>
</template>

<script setup>
import { questionNumber } from '../lib/subject.js';
import { escapeHtml } from '../lib/math.js';
import { richSummaryHtml } from '../lib/richText.js';

/* Liste du sujet, une ligne par élément, pour s'y déplacer ; un signe marque ce qui est à compléter. */
defineProps({
    items: { type: Array, required: true },
    selected: { type: Number, default: -1 },
    /** Ce qui manque à chaque élément (incompleteReason), dans le même ordre ; vide si rien */
    problems: { type: Array, default: () => [] },
});
defineEmits(['pick']);
</script>
