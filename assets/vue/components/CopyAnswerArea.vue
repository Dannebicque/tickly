<template>
    <div class="copy-area" :class="{ 'copy-area--dots': lines.dots }" :style="{ '--lines': lines.count, '--line-height': lines.height }" aria-hidden="true">
        <template v-if="lines.dots">
            <span v-for="n in lines.count" :key="n" class="copy-area__line" :style="{ '--n': n }"></span>
        </template>
    </div>
    <div class="copy-grading">
        <i>{{ reserved }}</i>
        <span v-for="v in gradingSteps(question.p)" :key="v" class="copy-grading__value"><span class="copy-box copy-box--grade"></span>{{ frNumber(v) }}</span>
    </div>
</template>

<script setup>
/*
 * Zone de réponse d'une question rédigée, comme open-zone() dans epreuve.typ :
 * un cadre de « nombre de lignes × hauteur de ligne », lignes pointillées ou non,
 * puis la zone de notation « Réservé à l'enseignant ».
 */
import { computed } from 'vue';
import { answerLines, frNumber, gradingSteps } from '../lib/subject.js';

const props = defineProps({
    question: { type: Object, required: true },
    reserved: { type: String, required: true },
});

const lines = computed(() => answerLines(props.question));
</script>
