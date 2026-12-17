<template>
    <div class="copy-id">
        <div class="copy-id__fields">
            <b>Identification</b>
            <span class="copy-id__label">Nom</span>
            <span class="copy-id__field"></span>
            <span class="copy-id__label">Prénom</span>
            <span class="copy-id__field"></span>
            <span class="copy-id__label">Classe / groupe</span>
            <span class="copy-id__field copy-id__field--short"></span>
            <p class="copy-id__help">
                <b>Numéro étudiant :</b> écrivez un chiffre par case en haut, puis noircissez la case correspondante dans chaque colonne.
                Exemple : <span class="copy-box copy-box--filled"></span> = case cochée.
            </p>
        </div>
        <div class="copy-id__number">
            <b class="copy-id__number-title">Numéro étudiant ({{ digits }} chiffres)</b>
            <div class="copy-id__grid" :style="{ gridTemplateColumns: `repeat(${digits}, auto)` }">
                <span v-for="c in digits" :key="`w${c}`" class="copy-id__write"></span>
                <template v-for="d in 10" :key="d">
                    <span v-for="c in digits" :key="`${d}-${c}`" class="copy-id__cell">{{ d - 1 }}</span>
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
/* Cadre d'identification de la copie, comme `identification` dans epreuve.typ (maquette validée copie.typ). */
defineProps({
    digits: { type: Number, default: 8 },
});
</script>
