// Alpine.js is automatically handled by Livewire 3
// No need to import or initialize it manually

// Import the ecotox modal component
import './alpine-components/ecotox-modal.js';

// Import the Empodat modal component
import './alpine-components/empodat-modal.js';

// Import the search parameters collapse component
// Import the multiselect combobox component
import './alpine-components/multiselect.js';

import './search-parameters-collapse.js';

// Register the components when Livewire starts Alpine
document.addEventListener('alpine:init', () => {
    Alpine.data('ecotoxModal', window.ecotoxModal);
    Alpine.data('empodatModal', window.empodatModal);
    Alpine.data('multiselect', window.multiselect);
});