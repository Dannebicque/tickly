/*
 * Point d'entrée JavaScript de Tickly.
 * - Stimulus (contrôleurs de assets/controllers/) et Turbo pour les pages Twig ;
 * - îlots Vue (assets/vue/controllers/) montés par {{ vue_component() }}.
 */
import { registerVueControllerComponents } from '@symfony/ux-vue';
import './stimulus_bootstrap.js';
import './styles/app.css';

registerVueControllerComponents(import.meta.webpackContext('./vue/controllers', {
    recursive: true,
    regExp: /\.vue$/,
}));
