// Format integer cents for display without float arithmetic.
export function formatCents(cents) {
    const euros = Math.trunc(cents / 100);
    const rest = String(cents % 100).padStart(2, '0');
    return `€${euros}.${rest}`;
}
