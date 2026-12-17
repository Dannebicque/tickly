<template>
    <div class="copy-instructions">
        <b>Consignes</b>
        <ul>
            <li>Utilisez un stylo <b>noir ou bleu foncé</b>. Noircissez entièrement la case : <span class="copy-box copy-box--filled"></span>. Ne faites pas de croix ni de rond.</li>
            <li>Pour corriger : effacez au correcteur blanc <b>sans redessiner la case</b>.</li>
            <li v-if="hasMultiple">Les questions marquées <span class="copy-tag copy-tag--strong">◆ {{ multipleLabel }}</span> peuvent avoir zéro, une ou plusieurs bonnes réponses. Les autres ont exactement une bonne réponse.</li>
            <li v-for="rule in rules" :key="rule">{{ rule }}</li>
            <li>Ne pliez pas la copie et n'écrivez pas dans les marges.</li>
        </ul>
    </div>
</template>

<script setup>
/* Consignes imprimées sous l'identification, comme `instructions` dans epreuve.typ : mêmes phrases. */
defineProps({
    hasMultiple: { type: Boolean, default: false },
    /** Phrases sur le barème (App\Print\CopyBuilder::ruleTexts) des types de questions présents */
    rules: { type: Array, default: () => [] },
    multipleLabel: { type: String, required: true },
});
</script>
