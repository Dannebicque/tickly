<template>
    <div>
        <h2 id="subject-list-title" style="font-size: var(--text-base); margin-bottom: 10px">
            Sujet <span class="note">· {{ questionCount }} question{{ questionCount > 1 ? 's' : '' }}, {{ pointsLabel(total) }}</span>
        </h2>
        <ol class="subject-list" aria-labelledby="subject-list-title">
            <li v-for="(item, i) in editor.state.items" :key="i" :class="{ 'is-grouped': item.k === 'q' && item.g }">
                <button
                    v-if="item.k === 'sec'"
                    type="button"
                    class="subject-item subject-item--section"
                    :aria-current="String(i === editor.state.selected)"
                    @click="$emit('pick', i)"
                >
                    <span class="subject-item__num" aria-hidden="true">§</span>
                    <span class="subject-item__text"><span class="sr-only">Section : </span>{{ item.t || 'Section sans titre' }}</span>
                </button>
                <button
                    v-else-if="item.k === 'grp'"
                    type="button"
                    class="subject-item subject-item--group"
                    :aria-current="String(i === editor.state.selected)"
                    @click="$emit('pick', i)"
                >
                    <span class="subject-item__num" aria-hidden="true">¶</span>
                    <span class="subject-item__text"><span class="sr-only">Texte commun : </span>{{ item.t || 'Texte commun' }}</span>
                    <span class="subject-item__meta">{{ groupMeta(i) }}</span>
                </button>
                <button
                    v-else-if="item.k === 'ann'"
                    type="button"
                    class="subject-item subject-item--appendix"
                    :aria-current="String(i === editor.state.selected)"
                    @click="$emit('pick', i)"
                >
                    <span class="subject-item__num"><span class="sr-only">Annexe </span>{{ letters[item.id] }}</span>
                    <span class="subject-item__text">{{ item.t || 'Annexe sans titre' }}</span>
                    <span class="subject-item__meta">Annexe · fin de la copie · [annexe:{{ item.id }}]</span>
                </button>
                <button
                    v-else
                    type="button"
                    class="subject-item"
                    :aria-current="String(i === editor.state.selected)"
                    @click="$emit('pick', i)"
                >
                    <span class="subject-item__num"><span class="sr-only">Question </span>{{ questionNumber(editor.state.items, i) }}</span>
                    <span class="subject-item__text" v-html="richSummaryHtml(item.e || 'Nouvelle question')"></span>
                    <span class="subject-item__meta">{{ TYPE_LABELS[item.ty] }} · {{ pointsLabel(item.p) }}</span>
                </button>
            </li>
        </ol>
        <div class="subject-add">
            <button class="btn" type="button" @click="$emit('add', 'question')">+ Question</button>
            <button class="btn" type="button" @click="$emit('add', 'group')">+ Texte commun</button>
            <button class="btn" type="button" @click="$emit('add', 'section')">+ Section</button>
            <button class="btn" type="button" @click="$emit('add', 'appendix')">+ Annexe</button>
        </div>
    </div>
</template>

<script setup>
import { computed, inject } from 'vue';
import { richSummaryHtml } from '../lib/richText.js';
import { EDITOR_KEY } from '../lib/editorStore.js';
import { TYPE_LABELS, appendixLetters, groupRange, pointsLabel, questionNumber, questions, totalPoints } from '../lib/subject.js';

defineEmits(['pick', 'add']);

const editor = inject(EDITOR_KEY);
const questionCount = computed(() => questions(editor.state.items).length);
const total = computed(() => totalPoints(editor.state.items));
const letters = computed(() => appendixLetters(editor.state.items));

const groupMeta = (i) => {
    const [first, last] = groupRange(editor.state.items, i);
    return 'Texte commun' + (first ? ` · questions ${first}${last > first ? ` à ${last}` : ''}` : ' · aucune question');
};
</script>
