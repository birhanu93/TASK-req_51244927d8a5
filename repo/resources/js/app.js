import * as apiClient from './api-client.js';
import * as formValidator from './form-validator.js';
import * as intentStatus from './intent-status.js';

// Expose the small browser-side modules on a single namespace so Livewire
// blade templates can pull them in via a deterministic entry point.
window.DealFlow = Object.freeze({
    api: apiClient,
    validate: formValidator,
    intent: intentStatus,
});
