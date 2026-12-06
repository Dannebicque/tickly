<template>
    <div ref="root" @keydown="onKey">
        <div v-if="allDone" class="empty">
            <h2 ref="doneTitle" tabindex="-1">Tout est vérifié</h2>
            <p>Les {{ cases.length }} cas douteux sont tranchés. Reste à contrôler l'identification des copies.</p>
            <a class="btn btn--primary" :href="identificationUrl">Contrôler l'identification</a>
        </div>

        <div v-else class="review">
            <div>
                <div class="row" style="justify-content: space-between; margin-bottom: 10px">
                    <h2 ref="caseTitle" tabindex="-1">Cas {{ index + 1 }} sur {{ cases.length }}</h2>
                    <div class="row">
                        <button class="btn btn--sm" type="button" :disabled="index === 0" @click="go(index - 1)">← Précédent</button>
                        <button class="btn btn--sm" type="button" :disabled="index === cases.length - 1" @click="go(index + 1)">Suivant →</button>
                    </div>
                </div>

                <div class="scan-crop" v-html="current.kind === 'box' ? boxCrop(current) : idCrop()"></div>

                <template v-if="current.kind === 'box'">
                    <dl class="facts">
                        <div><dt>Copie</dt><dd>{{ current.copy }} · {{ current.student }}</dd></div>
                        <div><dt>Case</dt><dd>Question {{ current.q }}, réponse {{ LETTERS[current.r] }}</dd></div>
                        <div><dt>Lecture automatique</dt><dd>{{ current.ink }} % noirci</dd></div>
                        <div><dt>Motif</dt><dd>{{ current.why }}</dd></div>
                    </dl>
                    <p class="note">Entre 35 % et 60 %, la lecture automatique ne tranche pas.</p>
                    <div class="decide">
                        <button class="btn btn--ok btn--lg" type="button" @click="decide(true)">Cochée <kbd>C</kbd></button>
                        <button class="btn btn--lg" type="button" @click="decide(false)">Non cochée <kbd>N</kbd></button>
                        <button class="btn btn--lg" type="button" disabled>Voir la page entière</button>
                    </div>
                </template>

                <template v-else>
                    <dl class="facts">
                        <div><dt>Copie</dt><dd>{{ current.copy }}</dd></div>
                        <div><dt>Numéro lu</dt><dd>{{ current.read }}</dd></div>
                        <div><dt>Motif</dt><dd>6e chiffre ambigu</dd></div>
                    </dl>
                    <div class="field" style="max-width: 420px">
                        <label for="verification-student">Associer la copie à</label>
                        <select id="verification-student" v-model="candidate" aria-describedby="verification-student-hint">
                            <option v-for="c in current.candidates" :key="c">{{ c }}</option>
                            <option>Autre élève de la liste…</option>
                        </select>
                        <p id="verification-student-hint" class="hint">Élèves de la liste dont le numéro correspond, nom manuscrit « {{ current.handwriting }} ».</p>
                    </div>
                    <div class="decide"><button class="btn btn--ok btn--lg" type="button" @click="associate">Associer</button></div>
                </template>

                <p v-if="decisions[index] !== undefined" class="badge badge--ok" style="margin-top: 12px">Décision : {{ label(index) }}</p>
            </div>

            <div class="card">
                <h2 style="font-size: var(--text-base)">{{ doneCount }} sur {{ cases.length }} tranchés</h2>
                <div class="progress" style="margin: 10px 0 14px" aria-hidden="true"><i :style="{ width: `${(doneCount / cases.length) * 100}%` }"></i></div>
                <ol class="queue">
                    <li v-for="(c, i) in cases" :key="i">
                        <button type="button" :aria-current="String(i === index)" @click="go(i)">
                            <span>Copie {{ c.copy }}<small>{{ c.kind === 'id' ? "Numéro d'élève" : `Q${c.q}, réponse ${LETTERS[c.r]}` }}</small></span>
                            <span v-if="decisions[i] !== undefined" class="badge badge--ok">{{ label(i) }}</span>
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
 * Îlot Vue de l'écran Vérification : la file des cases douteuses.
 * Clavier : C cochée, N non cochée, flèches pour naviguer. Les raccourcis ne
 * s'activent que dans cette zone et jamais pendant une saisie.
 */
import { computed, nextTick, reactive, ref, watch } from 'vue';
import { LETTERS, pointsLabel } from '../lib/subject.js';

const props = defineProps({
    cases: { type: Array, required: true },
    questions: { type: Array, required: true },
    identificationUrl: { type: String, required: true },
});

const index = ref(0);
const decisions = reactive({});
const announcement = ref('');
const candidate = ref('');
const caseTitle = ref(null);
const doneTitle = ref(null);

const current = computed(() => props.cases[index.value]);
const doneCount = computed(() => Object.keys(decisions).length);
const allDone = computed(() => doneCount.value === props.cases.length);

watch(current, (c) => (candidate.value = c?.candidates?.[0] ?? ''), { immediate: true });

const label = (i) => {
    const d = decisions[i];
    if (props.cases[i].kind === 'id') return 'Associée';
    return d ? 'Cochée' : 'Non cochée';
};

const focusTitle = async () => {
    await nextTick();
    (allDone.value ? doneTitle : caseTitle).value?.focus();
};

const go = (i) => {
    if (i < 0 || i >= props.cases.length) return;
    index.value = i;
    focusTitle();
};

const next = (message) => {
    const ahead = props.cases.findIndex((c, i) => i > index.value && decisions[i] === undefined);
    const any = props.cases.findIndex((c, i) => decisions[i] === undefined);
    if (any < 0) {
        announcement.value = `${message} Tous les cas sont tranchés.`;
    } else {
        index.value = ahead >= 0 ? ahead : any;
        announcement.value = `${message} Cas suivant : copie ${current.value.copy}.`;
    }
    focusTitle();
};

const decide = (checked) => {
    if (current.value.kind !== 'box') return;
    decisions[index.value] = checked;
    next(`Copie ${current.value.copy} : ${checked ? 'cochée' : 'non cochée'}.`);
};

const associate = () => {
    decisions[index.value] = candidate.value;
    next(`Copie ${current.value.copy} associée à ${candidate.value.split(' · ').pop()}.`);
};

const onKey = (event) => {
    if (allDone.value || event.target.matches('input, select, textarea') || event.ctrlKey || event.metaKey || event.altKey) return;
    const key = event.key.toLowerCase();
    if (key === 'c' && current.value.kind === 'box') decide(true);
    else if (key === 'n' && current.value.kind === 'box') decide(false);
    else if (event.key === 'ArrowRight') go(index.value + 1);
    else if (event.key === 'ArrowLeft') go(index.value - 1);
    else return;
    event.preventDefault();
};

/* Extraits de scan simulés (SVG). Dans l'application : l'image réelle découpée autour de la case. */
const boxCrop = (c) => {
    const q = props.questions[c.q - 1] ?? props.questions[0];
    let s = `<svg viewBox="0 0 480 190" role="img" aria-label="Extrait du scan : question ${c.q}, réponse ${LETTERS[c.r]} encadrée en violet"><rect width="480" height="190" fill="#efeee9"/>`;
    s += `<text x="20" y="34" font-family="Georgia,serif" font-size="17" fill="#222">Question ${c.q} · ${pointsLabel(q.p)}${q.ty === 'm' ? '   ◆ plusieurs réponses possibles' : ''}</text>`;
    const n = Math.min(4, q.a.length || 4);
    for (let j = 0; j < n; j++) {
        const x = 30 + j * 110;
        const y = 80;
        s += `<rect x="${x}" y="${y}" width="30" height="30" fill="#fbfaf6" stroke="#1a1a1a" stroke-width="2.5"/><text x="${x + 40}" y="${y + 22}" font-family="Figtree,sans-serif" font-weight="700" font-size="17" fill="#222">${LETTERS[j]}</text>`;
        if (j === c.r) {
            if (c.look === 'light') s += `<path d="M${x + 5} ${y + 24}l18-18M${x + 7} ${y + 27}l17-19M${x + 4} ${y + 18}l14-14" stroke="#6d7790" stroke-width="2" opacity=".55"/>`;
            if (c.look === 'rature') s += `<rect x="${x + 3}" y="${y + 3}" width="24" height="24" fill="#2a3045" opacity=".85"/><path d="M${x - 8} ${y - 6}c20 10 30 30 46 44M${x + 40} ${y - 4}c-18 16-30 26-48 40" stroke="#2a3045" stroke-width="3" fill="none"/>`;
            if (c.look === 'overflow') s += `<path d="M${x + 2} ${y + 12}l10 14 34-44" stroke="#2a3045" stroke-width="4" fill="none" stroke-linecap="round"/>`;
            if (c.look === 'cross') s += `<path d="M${x + 4} ${y + 4}l22 22M${x + 26} ${y + 4}l-22 22" stroke="#2a3045" stroke-width="3.5" stroke-linecap="round"/>`;
            s += `<rect x="${x - 10}" y="${y - 10}" width="80" height="50" rx="6" fill="none" stroke="#5b2fc9" stroke-width="3"/>`;
        } else if (j === (c.r + 2) % n && q.ty === 'm') {
            s += `<rect x="${x + 4}" y="${y + 4}" width="22" height="22" fill="#2a3045"/>`;
        }
    }
    return `${s}<text x="20" y="165" font-family="Figtree,sans-serif" font-size="13" fill="#555">Copie ${c.copy} · page ${c.q > 3 ? 2 : 1}</text></svg>`;
};

const idCrop = () => {
    const digits = '22134087';
    let s = '<svg viewBox="0 0 480 190" role="img" aria-label="Extrait du scan : grille du numéro étudiant, 6e chiffre ambigu"><rect width="480" height="190" fill="#efeee9"/><text x="20" y="28" font-family="Figtree,sans-serif" font-size="14" fill="#222">N° étudiant</text>';
    for (let col = 0; col < 8; col++) {
        for (let r = 0; r < 10; r++) {
            const x = 24 + col * 28;
            const y = 40 + r * 14;
            s += `<rect x="${x}" y="${y}" width="10" height="10" fill="#fbfaf6" stroke="#222" stroke-width="1.2"/>`;
            if (Number(digits[col]) === r && col !== 5) s += `<rect x="${x + 1.5}" y="${y + 1.5}" width="7" height="7" fill="#2a3045"/>`;
            if (col === 5 && [0, 1, 6].includes(r)) s += `<rect x="${x + 1.5}" y="${y + 1.5}" width="7" height="7" fill="#2a3045" opacity="${r === 0 ? 0.5 : 0.35}"/>`;
        }
    }
    return `${s}<rect x="${24 + 5 * 28 - 8}" y="32" width="26" height="152" rx="5" fill="none" stroke="#5b2fc9" stroke-width="3"/><text x="290" y="70" font-family="Caveat,cursive" font-size="26" fill="#223">N. Petit</text><path d="M290 80h150" stroke="#999"/></svg>`;
};
</script>
