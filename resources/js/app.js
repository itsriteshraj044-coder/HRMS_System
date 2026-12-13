import './bootstrap';
import { createIcons } from 'lucide';
import * as icons from './icons';

// Render <i data-lucide="name"></i> placeholders. Re-run after Livewire
// DOM updates so dynamically inserted icons render too.
const renderIcons = () => createIcons({ icons, attrs: { 'aria-hidden': 'true' } });

document.addEventListener('DOMContentLoaded', renderIcons);

// Progressive Web App: register the service worker when the page offers one.
const sw = document.querySelector('meta[name="hrms-sw"]')?.getAttribute('content');
if (sw && 'serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register(sw, { scope: '/' }).catch(() => {}));
}
document.addEventListener('livewire:navigated', renderIcons);
document.addEventListener('livewire:init', () => {
    window.Livewire?.hook('morph.updated', () => renderIcons());
});
