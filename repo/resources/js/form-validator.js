// Mirror of the server-side password + identifier rules enforced by the
// Laravel `CredentialVerifier` + project policies. Kept in JS so the
// Livewire forms can give inline feedback without waiting for a round-trip
// and — critically — so the FE and BE agree on the exact regex surfaces.

export const PASSWORD_MIN = 12;

export function validatePassword(password) {
    const errors = [];
    if (typeof password !== 'string') {
        return ['password must be a string'];
    }
    if (password.length < PASSWORD_MIN) {
        errors.push(`must be at least ${PASSWORD_MIN} characters`);
    }
    if (!/[a-z]/.test(password)) errors.push('must contain a lowercase letter');
    if (!/[A-Z]/.test(password)) errors.push('must contain an uppercase letter');
    if (!/[0-9]/.test(password)) errors.push('must contain a digit');
    if (!/[^\w\s]/.test(password)) errors.push('must contain a symbol');
    return errors;
}

export function validateIdentifier(identifier) {
    if (typeof identifier !== 'string' || identifier.trim() === '') {
        return ['identifier is required'];
    }
    if (identifier.length > 200) {
        return ['identifier is too long'];
    }
    return [];
}

export function validateProjectDraft(draft) {
    const errors = {};
    if (!draft || typeof draft !== 'object') {
        return { _form: ['payload is required'] };
    }
    if (!draft.title || String(draft.title).trim().length === 0) {
        errors.title = ['title is required'];
    } else if (String(draft.title).length > 160) {
        errors.title = ['title is too long (max 160)'];
    }
    if (!draft.category || String(draft.category).trim().length === 0) {
        errors.category = ['category is required'];
    }
    if (!draft.description || String(draft.description).trim().length === 0) {
        errors.description = ['description is required'];
    } else if (String(draft.description).length > 5000) {
        errors.description = ['description is too long (max 5000)'];
    }
    if (!['open', 'closed', 'archived'].includes(draft.status)) {
        errors.status = ['status must be one of open, closed, archived'];
    }
    if (draft.capacity !== undefined && draft.capacity !== null) {
        const n = Number(draft.capacity);
        if (!Number.isInteger(n) || n < 0 || n > 100000) {
            errors.capacity = ['capacity must be an integer between 0 and 100000'];
        }
    }
    return errors;
}

export function isValid(errors) {
    if (!errors) return true;
    if (Array.isArray(errors)) return errors.length === 0;
    return Object.keys(errors).length === 0;
}
