/*
 * Point d'entrée JavaScript de Tickly.
 * - Stimulus (contrôleurs de assets/controllers/ et controllers.json) et Turbo pour les pages Twig ;
 * - îlots Vue (assets/vue/controllers/) montés par {{ vue_component() }}.
 */
import { startStimulusApp } from '@symfony/reprise/stimulus';
import { registerVueControllerComponents } from '@symfony/ux-vue';
import { startPageFocus } from './lib/pageFocus.js';
import './styles/app.css';

// UX Vue attend un contexte « à la webpack » (fonction + keys()) : on l'adapte depuis import.meta.glob,
// avec un chargement à la demande de chaque îlot.
const vueModules = import.meta.glob('./vue/controllers/**/*.vue');
const vueContext = (key) => vueModules[key.replace('./', './vue/controllers/')]();
vueContext.keys = () => Object.keys(vueModules).map((path) => path.replace('./vue/controllers/', './'));
registerVueControllerComponents(vueContext);

startPageFocus();
startStimulusApp();
