<template>
    <details v-if="images.uploadUrl" class="panel image-insert" @toggle="onToggle">
        <summary><b>Insérer une image</b></summary>
        <p class="hint" style="margin: 4px 0 12px">PNG ou JPEG, 2 Mo au plus. Sur la copie, l'image tient dans la largeur de la page, 6,5 cm de haut au plus (2,5 cm dans une réponse).</p>
        <div class="field">
            <label :for="`image-file-${uid}`">Fichier</label>
            <input :id="`image-file-${uid}`" ref="fileInput" type="file" accept="image/png,image/jpeg" @change="onFile">
        </div>
        <img v-if="previewUrl" :src="previewUrl" class="image-insert__preview" alt="Image choisie, avant envoi">
        <div class="field">
            <label :for="`image-alt-${uid}`">Texte alternatif (obligatoire)</label>
            <input :id="`image-alt-${uid}`" v-model="alt" type="text" :aria-describedby="`image-alt-hint-${uid}`" :aria-invalid="String(missingAlt)">
            <p :id="`image-alt-hint-${uid}`" class="hint">Ce que l'image apporte à la question, pour qui ne la voit pas. Par exemple : « Courbe de f, croissante de 0 à 2 puis décroissante ».</p>
        </div>
        <div v-if="targets.length > 1" class="field">
            <label :for="`image-target-${uid}`">Placer dans</label>
            <select :id="`image-target-${uid}`" v-model="target">
                <option v-for="(t, i) in targets" :key="t.label" :value="i">{{ t.label }}</option>
            </select>
        </div>
        <button class="btn btn--sm btn--primary" type="button" :disabled="sending" @click="insert">{{ sending ? 'Envoi…' : 'Insérer l\'image' }}</button>
        <p class="field-error" role="alert">{{ error }}</p>
        <p class="sr-only" role="status">{{ status }}</p>
    </details>
</template>

<script setup>
/*
 * Envoi d'une image puis insertion de ![description](nom) dans un texte du sujet.
 * targets : [{ label, insert(markup) }], par exemple l'énoncé puis chaque réponse.
 */
import { computed, inject, onBeforeUnmount, ref, useId } from 'vue';
import { imageMarkup, uploadImage } from '../lib/images.js';

const props = defineProps({
    targets: { type: Array, required: true },
});

const images = inject('images', { uploadUrl: '', csrfToken: '', names: [] });
const uid = useId();
const fileInput = ref(null);
const file = ref(null);
const previewUrl = ref('');
const alt = ref('');
const target = ref(0);
const sending = ref(false);
const error = ref('');
const status = ref('');
const tried = ref(false);
const missingAlt = computed(() => tried.value && !alt.value.trim());

const revoke = () => previewUrl.value && URL.revokeObjectURL(previewUrl.value);
onBeforeUnmount(revoke);

const onToggle = () => {
    error.value = '';
};

const onFile = (event) => {
    revoke();
    file.value = event.target.files?.[0] ?? null;
    previewUrl.value = file.value ? URL.createObjectURL(file.value) : '';
    error.value = '';
};

const insert = async () => {
    tried.value = true;
    status.value = '';
    if (!file.value) {
        error.value = 'Choisissez d\'abord un fichier PNG ou JPEG.';
        fileInput.value?.focus();
        return;
    }
    if (!alt.value.trim()) {
        error.value = 'Écrivez le texte alternatif : il décrit l\'image pour qui ne la voit pas.';
        document.getElementById(`image-alt-${uid}`)?.focus();
        return;
    }
    sending.value = true;
    error.value = '';
    try {
        const { name } = await uploadImage(images.uploadUrl, images.csrfToken, file.value);
        if (!images.names.includes(name)) images.names.push(name);
        const destination = props.targets[target.value] ?? props.targets[0];
        destination.insert(imageMarkup(alt.value, name));
        status.value = `Image insérée : ${destination.label.toLowerCase()}.`;
        revoke();
        file.value = null;
        previewUrl.value = '';
        alt.value = '';
        tried.value = false;
        if (fileInput.value) fileInput.value.value = '';
    } catch (e) {
        error.value = e.message;
    } finally {
        sending.value = false;
    }
};
</script>
