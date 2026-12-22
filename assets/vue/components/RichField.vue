<template>
    <div class="field rich">
        <div class="rich__head">
            <label :for="id">{{ label }}</label>
            <div class="rich__tools" role="group" :aria-label="`Mise en forme : ${label}`">
                <button v-for="tool in TOOLS" :key="tool.name" type="button" :title="tool.name" :aria-label="tool.name" @click="wrap(tool)">
                    <span :class="`rich__${tool.look}`" aria-hidden="true">{{ tool.text }}</span>
                </button>
                <button v-if="withImage" ref="imageButton" type="button" :aria-expanded="String(imageOpen)" @click="$emit('update:imageOpen', !imageOpen)">Image</button>
                <MenuButton v-if="appendices.length" :items="appendixItems" :aria-label="`Annexe : renvoyer depuis ${label}`" btn-class="rich__menu">Annexe</MenuButton>
                <button type="button" :aria-expanded="String(help)" :aria-controls="`${id}-help`" @click="help = !help">Aide<span class="sr-only"> à la saisie</span></button>
            </div>
        </div>
        <textarea :id="id" ref="area" rows="1" :value="modelValue" :aria-describedby="hint ? `${id}-hint` : undefined" @input="onInput"></textarea>
        <p v-if="hint" :id="`${id}-hint`" class="hint">{{ hint }}</p>
        <div v-show="help" :id="`${id}-help`" class="rich__help">
            <p><code>$x^2$</code> formule</p>
            <p><code>**mot**</code> gras</p>
            <p><code>*mot*</code> italique</p>
            <p><code>`x = 1`</code> code dans la phrase</p>
            <p>Bloc de code : entre deux lignes <code>```</code> ; la première peut donner le langage, <code>```python</code></p>
        </div>
        <slot />
        <div v-if="marked" class="rich__result"><span class="note">Imprimé&nbsp;:</span><div class="serif" v-html="render(modelValue)"></div></div>
    </div>
</template>

<script setup>
/*
 * Zone de texte du sujet : elle grandit avec son contenu, les boutons entourent la sélection
 * (ou se placent au curseur), et le rendu imprimé n'apparaît que s'il diffère du texte saisi.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { isMarkedUp } from '../lib/richText.js';
import MenuButton from './MenuButton.vue';

const props = defineProps({
    id: { type: String, required: true },
    label: { type: String, required: true },
    modelValue: { type: String, default: '' },
    hint: { type: String, default: '' },
    /** Texte du sujet → HTML sûr, images et lettres d'annexe comprises */
    render: { type: Function, required: true },
    /** Annexes de l'épreuve : [{ id, label }] */
    appendices: { type: Array, default: () => [] },
    withImage: { type: Boolean, default: false },
    imageOpen: { type: Boolean, default: false },
});
const emit = defineEmits(['update:modelValue', 'update:imageOpen']);

const TOOLS = [
    { name: 'Gras', text: 'G', before: '**', after: '**', look: 'bold' },
    { name: 'Italique', text: 'I', before: '*', after: '*', look: 'italic' },
    { name: 'Formule', text: '∑', before: '$', after: '$', look: 'math' },
    { name: 'Code', text: '</>', before: '`', after: '`', look: 'code' },
];

const area = ref(null);
const imageButton = ref(null);
const help = ref(false);
const marked = computed(() => isMarkedUp(props.modelValue));

const grow = () => {
    if (!area.value) return;
    area.value.style.height = 'auto';
    area.value.style.height = `${area.value.scrollHeight + 2}px`;
};
/* La largeur change aussi la hauteur : aperçu ouvert, fenêtre redimensionnée, police chargée */
let lastWidth = 0;
const observer = new ResizeObserver(() => {
    if (area.value?.offsetWidth === lastWidth) return;
    lastWidth = area.value?.offsetWidth ?? 0;
    grow();
});
onMounted(() => {
    grow();
    observer.observe(area.value);
    document.fonts?.ready.then(grow);
});
onBeforeUnmount(() => observer.disconnect());
watch(() => props.modelValue, () => nextTick(grow));

const onInput = (event) => emit('update:modelValue', event.target.value);

const wrap = async ({ before, after }) => {
    const { selectionStart: start, selectionEnd: end } = area.value;
    const text = props.modelValue ?? '';
    emit('update:modelValue', text.slice(0, start) + before + text.slice(start, end) + after + text.slice(end));
    await nextTick();
    area.value.focus();
    area.value.setSelectionRange(start + before.length, end + before.length);
};

const appendixItems = computed(() => props.appendices.map((a) => ({
    label: `Renvoyer à l'${a.label.charAt(0).toLowerCase()}${a.label.slice(1)}`,
    run: () => wrap({ before: `[annexe:${a.id}]`, after: '' }),
})));

defineExpose({ focusImageButton: () => imageButton.value?.focus() });
</script>
