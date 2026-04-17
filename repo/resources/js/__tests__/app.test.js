import { afterEach, beforeEach, describe, expect, it } from 'vitest';

// The app entry wires the three feature modules onto window.DealFlow so
// Livewire blade templates can find them at a deterministic path. This
// test verifies the wiring in a jsdom environment without mocking.

describe('resources/js/app.js entry point', () => {
    const originalDealFlow = globalThis.window?.DealFlow;

    beforeEach(async () => {
        // Re-import the module fresh so the side-effect (window assignment)
        // runs inside the test context and is observable.
        globalThis.window.DealFlow = undefined;
        await import('../app.js');
    });

    afterEach(() => {
        globalThis.window.DealFlow = originalDealFlow;
    });

    it('attaches DealFlow to the window object', () => {
        expect(globalThis.window.DealFlow).toBeDefined();
    });

    it('exposes the three expected sub-modules', () => {
        const d = globalThis.window.DealFlow;
        expect(typeof d.api.buildUrl).toBe('function');
        expect(typeof d.api.request).toBe('function');
        expect(typeof d.validate.validatePassword).toBe('function');
        expect(typeof d.intent.badgeFor).toBe('function');
    });

    it('is frozen so other scripts on the page cannot rewire it', () => {
        expect(Object.isFrozen(globalThis.window.DealFlow)).toBe(true);
    });
});
