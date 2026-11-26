/**
 * Admin Panel JavaScript entry point (compiled by Vite), loaded only by the
 * admin layout. The public site's script (app.js) is not loaded in the Admin
 * Panel, and this file is never loaded on public pages.
 *
 * Everything in the Admin Panel works without JavaScript (normal links and
 * forms); scripts here only add conveniences.
 */
import { initConfirmations } from './admin/confirm';
import { initImagePreviews } from './admin/image-preview';
import { initModelPage } from './admin/model-page';

initConfirmations(); // forms with data-confirm="…" ask before submitting
initImagePreviews(); // file inputs with data-image-preview show the chosen photograph
initModelPage(); // 3D model page: preview, approve gating, refresh while optimising (Three.js loads on demand)
