import { describe, expect, it } from 'vitest';
import {
    INTENT_STATUSES,
    allowedTransitions,
    badgeFor,
    isTerminal,
} from '../intent-status.js';

describe('INTENT_STATUSES map', () => {
    it('contains every status the backend enum uses', () => {
        // Lock-step with app/Enums/IntentStatus.php — if this ever drifts the
        // badge will silently fall through to "unknown".
        expect(Object.keys(INTENT_STATUSES).sort()).toEqual([
            'accepted', 'closed', 'in_review', 'submitted', 'waitlisted', 'withdrawn',
        ]);
    });

    it('is frozen to prevent accidental mutation at runtime', () => {
        expect(Object.isFrozen(INTENT_STATUSES)).toBe(true);
    });
});

describe('badgeFor', () => {
    it('returns the mapped label and tone for a known status', () => {
        expect(badgeFor('accepted')).toEqual({
            label: 'Accepted', tone: 'success', terminal: true,
        });
        expect(badgeFor('submitted')).toEqual({
            label: 'Submitted', tone: 'info', terminal: false,
        });
    });

    it('falls back to a muted "unknown" badge when the status is unrecognised', () => {
        expect(badgeFor('??')).toEqual({
            label: '??', tone: 'muted', terminal: false,
        });
        expect(badgeFor(undefined)).toEqual({
            label: 'unknown', tone: 'muted', terminal: false,
        });
    });

    it('returns a fresh object each call (callers can safely mutate it)', () => {
        const a = badgeFor('accepted');
        a.label = 'mutated';
        expect(badgeFor('accepted').label).toBe('Accepted');
    });
});

describe('isTerminal', () => {
    it.each([
        ['accepted', true],
        ['closed', true],
        ['withdrawn', true],
        ['submitted', false],
        ['in_review', false],
        ['waitlisted', false],
        ['bogus', false],
    ])('marks %s as terminal=%s', (status, expected) => {
        expect(isTerminal(status)).toBe(expected);
    });
});

describe('allowedTransitions', () => {
    it('allows submitted -> in_review and submitted -> closed', () => {
        expect(allowedTransitions('submitted')).toEqual(['in_review', 'closed']);
    });

    it('allows in_review to advance to accepted/waitlisted/closed', () => {
        expect(allowedTransitions('in_review')).toEqual(['accepted', 'waitlisted', 'closed']);
    });

    it('allows waitlisted -> accepted or closed', () => {
        expect(allowedTransitions('waitlisted')).toEqual(['accepted', 'closed']);
    });

    it('returns no transitions for terminal statuses', () => {
        expect(allowedTransitions('closed')).toEqual([]);
        expect(allowedTransitions('withdrawn')).toEqual([]);
    });
});
