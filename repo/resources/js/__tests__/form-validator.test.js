import { describe, expect, it } from 'vitest';
import {
    PASSWORD_MIN,
    isValid,
    validateIdentifier,
    validatePassword,
    validateProjectDraft,
} from '../form-validator.js';

describe('validatePassword', () => {
    it('requires at least 12 chars, upper, lower, digit, symbol', () => {
        expect(PASSWORD_MIN).toBe(12);
        const errs = validatePassword('abc');
        expect(errs).toEqual(expect.arrayContaining([
            expect.stringContaining('at least 12'),
            expect.stringContaining('uppercase'),
            expect.stringContaining('digit'),
            expect.stringContaining('symbol'),
        ]));
    });

    it('accepts a compliant password', () => {
        expect(validatePassword('Correct!Horse42')).toEqual([]);
        expect(isValid(validatePassword('Correct!Horse42'))).toBe(true);
    });

    it('rejects purely alphabetic long passwords (no digit, no symbol)', () => {
        expect(validatePassword('ThisIsLongEnoughButNoDigitsOrSymbols')).toEqual(
            expect.arrayContaining([
                expect.stringContaining('digit'),
                expect.stringContaining('symbol'),
            ]),
        );
    });

    it('rejects non-string input loudly', () => {
        expect(validatePassword(12345678)).toEqual(['password must be a string']);
    });
});

describe('validateIdentifier', () => {
    it('rejects empty strings', () => {
        expect(validateIdentifier('')).toEqual(['identifier is required']);
        expect(validateIdentifier('   ')).toEqual(['identifier is required']);
    });

    it('accepts normal emails and usernames', () => {
        expect(validateIdentifier('admin@dealflow.local')).toEqual([]);
        expect(validateIdentifier('editor-1')).toEqual([]);
    });

    it('rejects identifiers longer than 200 chars', () => {
        expect(validateIdentifier('x'.repeat(201))).toEqual(['identifier is too long']);
    });
});

describe('validateProjectDraft', () => {
    const base = {
        title: 'Grid upgrade',
        category: 'energy',
        description: 'Upgrade the regional grid by Q3.',
        status: 'open',
        capacity: 25,
    };

    it('accepts a valid draft', () => {
        expect(validateProjectDraft(base)).toEqual({});
        expect(isValid(validateProjectDraft(base))).toBe(true);
    });

    it('reports missing required fields', () => {
        const errs = validateProjectDraft({});
        expect(errs.title).toBeDefined();
        expect(errs.category).toBeDefined();
        expect(errs.description).toBeDefined();
        expect(errs.status).toBeDefined();
    });

    it('rejects unknown status values — matches BE enum', () => {
        const errs = validateProjectDraft({ ...base, status: 'draft' });
        expect(errs.status).toEqual(['status must be one of open, closed, archived']);
    });

    it('caps title at 160 and description at 5000 to match BE rules', () => {
        const errs = validateProjectDraft({
            ...base,
            title: 'x'.repeat(161),
            description: 'y'.repeat(5001),
        });
        expect(errs.title).toBeDefined();
        expect(errs.description).toBeDefined();
    });

    it('rejects non-integer or out-of-range capacity', () => {
        expect(validateProjectDraft({ ...base, capacity: -1 }).capacity).toBeDefined();
        expect(validateProjectDraft({ ...base, capacity: 100001 }).capacity).toBeDefined();
        expect(validateProjectDraft({ ...base, capacity: 4.5 }).capacity).toBeDefined();
    });

    it('returns a form-level error when the payload is nullish', () => {
        expect(validateProjectDraft(null)).toEqual({ _form: ['payload is required'] });
    });
});

describe('isValid', () => {
    it('treats an empty errors object as valid', () => {
        expect(isValid({})).toBe(true);
    });
    it('treats populated errors as invalid', () => {
        expect(isValid({ title: ['nope'] })).toBe(false);
    });
    it('handles array-shape errors too', () => {
        expect(isValid([])).toBe(true);
        expect(isValid(['something'])).toBe(false);
    });
});
