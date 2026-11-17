/**
 * Main JavaScript entry point (compiled by Vite), loaded on every page.
 * Page-specific scripts (e.g. the Jesko 3D experience) are separate entries.
 */
import './bootstrap';
import { initDialogs } from './site/dialogs';
import { initSearch } from './site/search';
import { initReveal } from './site/reveal';

initDialogs();
initSearch();
initReveal();
