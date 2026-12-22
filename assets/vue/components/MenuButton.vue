<template>
    <span ref="root" class="menu" @focusout="onFocusOut">
        <button ref="trigger" type="button" class="btn" :class="btnClass" aria-haspopup="menu" :aria-expanded="String(open)" :aria-label="ariaLabel" @click="toggle" @keydown.down.prevent="show(0)" @keydown.up.prevent="show(-1)">
            <slot><svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><circle cx="5" cy="12" r="2.2" /><circle cx="12" cy="12" r="2.2" /><circle cx="19" cy="12" r="2.2" /></svg></slot>
        </button>
        <ul v-if="open" ref="list" role="menu" class="menu__list" :aria-label="ariaLabel" @keydown="onKey">
            <li v-for="it in items" :key="it.label" role="none">
                <a v-if="it.href" role="menuitem" tabindex="-1" :href="it.href" :download="it.download ? '' : undefined" :target="it.newTab ? '_blank' : undefined" :rel="it.newTab ? 'noopener' : undefined" @click="open = false">{{ it.label }}<span v-if="it.newTab" class="sr-only"> (nouvel onglet)</span></a>
                <button v-else type="button" role="menuitem" tabindex="-1" :class="{ 'is-danger': it.danger }" :aria-disabled="it.disabled ? 'true' : undefined" @click="run(it)">
                    <span>{{ it.label }}</span><kbd v-if="it.keys" aria-hidden="true">{{ it.keys }}</kbd>
                </button>
            </li>
        </ul>
    </span>
</template>

<script setup>
/*
 * Bouton de menu (motif ARIA « menu button ») : flèches, Début, Fin, Échap ; le focus revient au bouton.
 * items : [{ label, run, disabled?, danger?, keys? }] pour une action, [{ label, href, download?, newTab? }] pour un lien.
 */
import { nextTick, ref } from 'vue';
defineProps({
    items: { type: Array, required: true },
    ariaLabel: { type: String, required: true },
    btnClass: { type: String, default: 'btn--ghost btn--icon' },
});

const open = ref(false);
const root = ref(null);
const trigger = ref(null);
const list = ref(null);
const entries = () => [...(list.value?.querySelectorAll('[role=menuitem]') ?? [])];
const show = async (i) => { open.value = true; await nextTick(); entries().at(i)?.focus(); };
const close = () => { open.value = false; trigger.value?.focus(); };
const toggle = () => (open.value ? close() : show(0));
const run = (it) => { if (it.disabled) return; close(); it.run(); };
const onFocusOut = (e) => { if (!root.value?.contains(e.relatedTarget)) open.value = false; };
const onKey = (e) => {
    const all = entries();
    const i = all.indexOf(document.activeElement);
    const to = { ArrowDown: (i + 1) % all.length, ArrowUp: (i + all.length - 1) % all.length, Home: 0, End: all.length - 1 }[e.key];
    if (to !== undefined) { e.preventDefault(); all[to].focus(); }
    else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); }
};
defineExpose({ focus: () => trigger.value?.focus() });
</script>
