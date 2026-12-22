<template>
    <div ref="root" @keydown="onKey">
        <div v-if="allDone" class="empty">
            <h2 ref="doneTitle" tabindex="-1">Tout est vérifié</h2>
            <p>Les {{ cases.length }} points à vérifier sont tranchés. Reste à contrôler l'identification des copies.</p>
            <div class="row">
                <a class="btn btn--primary" :href="identificationUrl">Contrôler l'identification</a>
                <button class="btn" type="button" @click="review">Revoir les décisions</button>
            </div>
        </div>

        <div v-else class="review">
            <div>
                <div class="row" style="justify-content: space-between; margin-bottom: 10px">
                    <h2 ref="titleEl" tabindex="-1">Point {{ index + 1 }} sur {{ cases.length }}</h2>
                    <div class="row">
                        <button class="btn btn--sm" type="button" :disabled="index === 0" @click="go(index - 1)">← Précédent</button>
                        <button class="btn btn--sm" type="button" :disabled="index === cases.length - 1" @click="go(index + 1)">Suivant →</button>
                    </div>
                </div>

                <div v-if="current.image" class="scan-crop">
                    <svg :viewBox="viewBox" role="img" :aria-label="cropDescription(current)">
                        <image :href="current.image" x="0" y="0" width="210" height="297" preserveAspectRatio="none" />
                        <rect v-for="(m, i) in current.marks" :key="i" class="scan-mark" :x="m.x - 1.2" :y="m.y - 1.2" :width="m.w + 2.4" :height="m.h + 2.4" rx="1" />
                    </svg>
                </div>
                <p v-else class="card note">Extrait indisponible : l'image de cette page n'a pas été gardée. Consultez la copie papier.</p>

                <dl class="facts">
                    <div><dt>Copie</dt><dd>{{ copyLabel(current.copy) }}, page {{ current.page }}</dd></div>
                    <div><dt>Point</dt><dd>{{ caseTitle(current) }}</dd></div>
                    <div v-if="current.type === 'box' && current.fill !== null"><dt>Lecture automatique</dt><dd>{{ current.fill }} % noirci</dd></div>
                    <div v-if="current.type === 'id'"><dt>Numéro lu</dt><dd>{{ current.read }}</dd></div>
                    <div><dt>Motif</dt><dd>{{ caseReason(current) }}</dd></div>
                </dl>

                <template v-if="current.type === 'box'">
                    <p class="note">Entre 12 % et 35 % de la case noircie, la lecture automatique ne tranche pas.</p>
                    <div class="decide">
                        <button class="btn btn--ok btn--lg" type="button" :aria-disabled="saving ? 'true' : undefined" @click="decide(true)">Cochée <kbd>C</kbd></button>
                        <button class="btn btn--lg" type="button" :aria-disabled="saving ? 'true' : undefined" @click="decide(false)">Non cochée <kbd>N</kbd></button>
                        <a v-if="current.image" class="btn btn--lg btn--ghost" :href="current.image" target="_blank" rel="noopener">Voir la page entière<span class="sr-only"> (nouvel onglet)</span></a>
                    </div>
                </template>

                <form v-else-if="current.type === 'several'" @submit.prevent="decide(choice)">
                    <fieldset class="field">
                        <legend>Réponse à garder</legend>
                        <label v-for="a in current.answers" :key="a" class="option">
                            <input v-model="choice" type="radio" name="verification-answer" :value="a"> Réponse {{ LETTERS[a] }}
                        </label>
                        <label class="option"><input v-model="choice" type="radio" name="verification-answer" :value="null"> Aucune : la question n'est pas répondue</label>
                    </fieldset>
                    <div class="decide">
                        <button class="btn btn--ok btn--lg" type="submit" :aria-disabled="saving ? 'true' : undefined">Valider</button>
                        <a v-if="current.image" class="btn btn--lg btn--ghost" :href="current.image" target="_blank" rel="noopener">Voir la page entière<span class="sr-only"> (nouvel onglet)</span></a>
                    </div>
                </form>

                <form v-else @submit.prevent="decide(number)">
                    <div class="field" style="max-width: 320px">
                        <label for="verification-number">Numéro d'élève ({{ digits }} chiffres)</label>
                        <input id="verification-number" v-model="number" type="text" inputmode="numeric" autocomplete="off" :maxlength="digits"
                            :aria-invalid="error ? 'true' : null" :aria-describedby="error ? 'verification-number-error' : 'verification-number-hint'"
                            @input="number = cleanNumber(number, digits)">
                        <p id="verification-number-hint" class="hint">Recopiez le numéro coché sur la copie ; les « ? » sont les chiffres illisibles.</p>
                    </div>
                    <div class="decide">
                        <button class="btn btn--ok btn--lg" type="submit" :aria-disabled="saving ? 'true' : undefined">Valider</button>
                        <a v-if="current.image" class="btn btn--lg btn--ghost" :href="current.image" target="_blank" rel="noopener">Voir la page entière<span class="sr-only"> (nouvel onglet)</span></a>
                    </div>
                </form>

                <p v-if="error" id="verification-number-error" class="field-error" role="alert" style="margin-top: 12px">{{ error }}</p>
                <p v-if="isDecided(current)" class="badge badge--ok" style="margin-top: 12px">Décision : {{ decisionLabel(current, decisions[current.id]) }}</p>
            </div>

            <div class="card">
                <h2 style="font-size: var(--text-base)">{{ doneCount }} sur {{ cases.length }} tranchés</h2>
                <div class="progress" style="margin: 10px 0 14px" aria-hidden="true"><i :style="{ width: `${(doneCount / cases.length) * 100}%` }"></i></div>
                <ol class="queue">
                    <li v-for="(c, i) in cases" :key="c.id">
                        <button type="button" :aria-current="String(i === index)" @click="go(i)">
                            <span>Copie {{ copyLabel(c.copy) }}<small>{{ caseTitle(c) }}</small></span>
                            <span v-if="isDecided(c)" class="badge badge--ok">{{ decisionLabel(c, decisions[c.id]) }}</span>
                            <span v-else class="badge badge--warn">À faire</span>
                        </button>
                    </li>
                </ol>
            </div>
        </div>

        <p class="sr-only" role="status">{{ announcement }}</p>
    </div>
</template>

<script setup>
/*
 * Îlot Vue de l'écran Vérification : la file des points à trancher (App\Scan\ReviewCases).
 * Chaque décision est enregistrée tout de suite. Clavier : C cochée, N non cochée, flèches
 * pour naviguer ; les raccourcis ne s'activent que dans cette zone et jamais pendant une saisie.
 */
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { LETTERS } from '../lib/subject.js';
import { caseReason, caseTitle, cleanNumber, copyLabel, cropDescription, decisionLabel, nextUndecided, postDecision } from '../lib/verification.js';

const props = defineProps({
    cases: { type: Array, required: true },
    decideUrl: { type: String, required: true },
    csrfToken: { type: String, required: true },
    identificationUrl: { type: String, required: true },
    idDigits: { type: Number, default: 8 },
});

const decisions = reactive(Object.fromEntries(props.cases.filter((c) => c.decided).map((c) => [c.id, c.decision])));
const isDecided = (c) => c.id in decisions;
const index = ref(Math.max(0, nextUndecided(props.cases, isDecided, -1)));
const reviewing = ref(false);
const announcement = ref('');
const error = ref('');
const saving = ref(false);
const choice = ref(null);
const number = ref('');
const titleEl = ref(null);
const doneTitle = ref(null);

const current = computed(() => props.cases[index.value]);
// Chiffres de la grille imprimée sur cette copie ; à défaut, le réglage de l'épreuve
const digits = computed(() => current.value?.digits ?? props.idDigits);
const doneCount = computed(() => props.cases.filter(isDecided).length);
const allDone = computed(() => !reviewing.value && doneCount.value === props.cases.length);
const viewBox = computed(() => {
    const r = current.value.region;
    return `${r.x} ${r.y} ${r.w} ${r.h}`;
});

watch(
    current,
    (c) => {
        error.value = '';
        choice.value = isDecided(c) && c.type === 'several' ? decisions[c.id] : (c.answers?.[0] ?? null);
        number.value = isDecided(c) && c.type === 'id' ? decisions[c.id] : cleanNumber(c.read ?? '', c.digits ?? props.idDigits);
    },
    { immediate: true },
);

const focusTitle = async () => {
    await nextTick();
    (allDone.value ? doneTitle : titleEl).value?.focus();
};

const go = (i) => {
    if (i < 0 || i >= props.cases.length) return;
    index.value = i;
    focusTitle();
};

const review = () => {
    reviewing.value = true;
    go(0);
};

const decide = async (value) => {
    if (saving.value) return;
    const c = current.value;
    saving.value = true;
    error.value = '';
    try {
        await postDecision(props.decideUrl, props.csrfToken, c.id, value);
    } catch (e) {
        error.value = e.message;
        announcement.value = e.message;
        return;
    } finally {
        saving.value = false;
    }
    decisions[c.id] = value;
    const label = decisionLabel(c, value);
    const message = `Copie ${copyLabel(c.copy)}, ${caseTitle(c)} : ${label.charAt(0).toLowerCase()}${label.slice(1)}.`;
    const next = nextUndecided(props.cases, isDecided, index.value);
    if (next < 0) {
        reviewing.value = false;
        announcement.value = `${message} Tous les points sont tranchés.`;
    } else {
        index.value = next;
        announcement.value = `${message} Point suivant : copie ${copyLabel(current.value.copy)}.`;
    }
    focusTitle();
};

const onKey = (event) => {
    if (allDone.value || event.target.matches('input, select, textarea') || event.ctrlKey || event.metaKey || event.altKey) return;
    const key = event.key.toLowerCase();
    if (key === 'c' && current.value.type === 'box') decide(true);
    else if (key === 'n' && current.value.type === 'box') decide(false);
    else if (event.key === 'ArrowRight') go(index.value + 1);
    else if (event.key === 'ArrowLeft') go(index.value - 1);
    else return;
    event.preventDefault();
};
</script>
