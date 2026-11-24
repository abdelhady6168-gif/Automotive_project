/**
 * Admin Panel JavaScript entry point (compiled by Vite), loaded only by the
 * admin layout. The public site's script (app.js) is not loaded in the Admin
 * Panel, and this file is never loaded on public pages.
 *
 * Everything in the Admin Panel works without JavaScript (normal links and
 * forms); scripts here only add conveniences.
 */
import { initConfirmations } from './admin/confirm';

initConfirmations(); // forms with data-confirm="…" ask before submitting
