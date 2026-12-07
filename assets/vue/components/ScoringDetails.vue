<template>
    <details class="panel scoring-details" :open="open" @toggle="onToggle">
        <summary><b>Barème détaillé</b><span v-if="hasStrategy" class="badge" style="margin-left: 8px">Réglé</span></summary>
        <p class="hint" style="margin: 4px 0 12px">
            Facultatif : précise le barème de l'épreuve<template v-if="section"> et de la section</template> pour cette question.
            <a :href="helpUrl">Tous les réglages</a>
        </p>
        <div class="field">
            <label :for="`item-scoring-${uid}`">Barème de la question</label>
            <input :id="`item-scoring-${uid}`" v-model="item.s" type="text" class="code" spellcheck="false" autocomplete="off" :aria-describedby="`item-scoring-hint-${uid}`" @input="changed">
            <p :id="`item-scoring-hint-${uid}`" class="hint">{{ item.ty === 'm' ? 'Par exemple retrait=3, toutourien=2 ou juste=1, faux=-0.5, plancher=0.' : 'Par exemple juste=2, faux=-1.' }}</p>
        </div>
        <fieldset>
            <legend>Barème d'une réponse</legend>
            <p class="hint" style="margin: 0 0 8px">{{ item.ty === 'm' ? 'Par exemple juste=2 pour une case qui compte double, faux=0 pour une erreur pardonnée.' : 'Par exemple points=-2 : points si cette réponse est cochée.' }}</p>
            <div v-for="(answer, j) in item.a" :key="j" class="scoring-details__answer">
                <label :for="`answer-scoring-${uid}-${j}`">Réponse {{ LETTERS[j] }}<span v-if="answer.ok"> (juste)</span></label>
                <input :id="`answer-scoring-${uid}-${j}`" v-model="answer.s" type="text" class="code" spellcheck="false" autocomplete="off" @input="changed">
            </div>
        </fieldset>

        <div class="scoring-details__preview" aria-live="polite" :aria-busy="String(loading)">
            <ul v-if="problems.length" class="field-error" style="padding-left: 20px">
                <li v-for="problem in problems" :key="problem">{{ problem }}</li>
            </ul>
            <template v-if="preview">
                <h3>Aperçu<span class="sr-only"> du barème de la question</span> : elle vaut {{ preview.max === null ? '—' : pointsLabel(preview.max) }}</h3>
                <table>
                    <caption class="sr-only">Points obtenus selon les cases cochées</caption>
                    <thead><tr><th scope="col">Cases cochées</th><th scope="col">Lettres</th><th scope="col" class="num">Points</th></tr></thead>
                    <tbody>
                        <tr v-for="row in preview.rows" :key="row.label">
                            <th scope="row">{{ row.label }}<span v-if="row.note" class="hint" style="display: block">{{ row.note }}</span></th>
                            <td>{{ row.boxes }}</td>
                            <td class="num">{{ row.points === null ? '—' : frNumber(row.points) }}</td>
                        </tr>
                    </tbody>
                </table>
            </template>
            <p v-else-if="!problems.length && !loading" class="hint">L'aperçu apparaît quand la question a au moins deux réponses, dont une juste.</p>
        </div>
    </details>
</template>

<script setup>
/*
 * Barème détaillé d'une question et de ses réponses, avec l'aperçu des points calculé par le serveur
 * (même moteur que les notes), à chaque modification.
 */
import { computed, inject, onBeforeUnmount, ref, watch } from 'vue';
import { EDITOR_KEY } from '../lib/editorStore.js';
import { LETTERS, frNumber, pointsLabel } from '../lib/subject.js';
import { scoringQuery } from '../lib/scoring.js';

const props = defineProps({
    item: { type: Object, required: true },
    section: { type: Object, default: null },
});

const editor = inject(EDITOR_KEY);
const previewUrl = inject('scoringPreviewUrl', '');
const helpUrl = inject('helpUrl', '/aide#bareme-detaille');
const uid = Math.random().toString(36).slice(2, 8);

const hasStrategy = computed(() => Boolean(props.item.s) || props.item.a.some((a) => a.s));
const open = ref(hasStrategy.value);
const preview = ref(null);
const problems = ref([]);
const loading = ref(false);
let timer = null;
let controller = null;

const refresh = async () => {
    if (!previewUrl || !open.value) return;
    controller?.abort();
    controller = new AbortController();
    loading.value = true;
    try {
        const response = await fetch(`${previewUrl}?${scoringQuery(props.item, props.section)}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
        const data = await response.json();
        preview.value = data.preview ?? null;
        problems.value = data.problems ?? (data.error ? [data.error] : []);
    } catch (e) {
        if (e.name !== 'AbortError') problems.value = ['Aperçu indisponible pour le moment.'];
    } finally {
        loading.value = false;
    }
};

const schedule = () => {
    clearTimeout(timer);
    timer = setTimeout(refresh, 400);
};

const changed = () => {
    editor.touch();
    schedule();
};

const onToggle = (event) => {
    open.value = event.target.open;
    if (open.value) refresh();
};

// Une autre question sélectionnée, une case juste changée, des points modifiés : l'aperçu suit
watch(() => [props.item, props.item.ty, props.item.p, props.item.a.map((a) => a.ok).join(), props.item.a.length, props.section?.ss, props.section?.sm], () => {
    open.value = open.value || hasStrategy.value;
    schedule();
}, { immediate: true });

onBeforeUnmount(() => {
    clearTimeout(timer);
    controller?.abort();
});
</script>
