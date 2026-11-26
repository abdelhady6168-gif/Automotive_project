/**
 * Main JavaScript entry point (compiled by Vite), loaded on every page.
 * Heavy page-specific code (Three.js for the 3D studio) is loaded on demand
 * with import(), so Vite puts it in a separate file that other pages never load.
 */
import './bootstrap';
import { initDialogs } from './site/dialogs';
import { initSearch } from './site/search';
import { initReveal } from './site/reveal';
import { initCollectionFilters } from './site/collection-filters';
import { initImageFallback } from './site/image-fallback';
import { initVehicleStudio } from './site/vehicle-studio';
import { initAccountMenu } from './site/account-menu';

initDialogs();
initSearch();
initReveal();
initCollectionFilters(); // does nothing on pages without a filter bar
initImageFallback(); // vehicle photographs that fail to load
initVehicleStudio(); // vehicle pages: the eight-scene 3D studio
initAccountMenu(); // the helmet account menu in the header (signed-in users)
