// Shared mapping of intent status values -> (label, tone) for the Livewire
// intent queue badge. Kept in JS so the in-page JS badge and the Blade
// partial (which reads the same list from the server-side enum) cannot
// drift.

export const INTENT_STATUSES = Object.freeze({
    submitted:  { label: 'Submitted',  tone: 'info',    terminal: false },
    in_review:  { label: 'In review',  tone: 'warn',    terminal: false },
    accepted:   { label: 'Accepted',   tone: 'success', terminal: true  },
    waitlisted: { label: 'Waitlisted', tone: 'warn',    terminal: false },
    closed:     { label: 'Closed',     tone: 'muted',   terminal: true  },
    withdrawn:  { label: 'Withdrawn',  tone: 'muted',   terminal: true  },
});

export function badgeFor(status) {
    const meta = INTENT_STATUSES[status];
    if (!meta) {
        return { label: status ?? 'unknown', tone: 'muted', terminal: false };
    }
    return { ...meta };
}

export function isTerminal(status) {
    return Boolean(INTENT_STATUSES[status]?.terminal);
}

export function allowedTransitions(status) {
    switch (status) {
        case 'submitted':  return ['in_review', 'closed'];
        case 'in_review':  return ['accepted', 'waitlisted', 'closed'];
        case 'accepted':   return ['closed'];
        case 'waitlisted': return ['accepted', 'closed'];
        default: return [];
    }
}
