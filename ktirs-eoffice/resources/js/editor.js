// Rich-text editor for the compose page only (kept out of the main bundle).
import 'trix';
import 'trix/dist/trix.css';

// File attachments go through the separate, checked upload field, never into the text.
document.addEventListener('trix-file-accept', (event) => event.preventDefault());
