import Alpine from 'alpinejs';

import createEcho from './echo';
import listenForDocumentUpdates from './document-updates';

window.Alpine = Alpine;

Alpine.start();

// Vite serves this as a module, so it runs after the document is parsed and
// the configuration the layout rendered is already in the DOM.
window.Echo = createEcho();

listenForDocumentUpdates();
