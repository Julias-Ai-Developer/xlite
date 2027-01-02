const months = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];

const formatDate = (value: string): string =>
    value.split('-').reverse().join('/');

export function formatDateRange(
    from: string,
    to: string,
    preset?: string,
): string {
    if (preset === 'today') return 'Today';
    if (preset === 'yesterday') return 'Yesterday';
    const start = new Date(`${from}T00:00:00Z`);
    const end = new Date(`${to}T00:00:00Z`);
    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()))
        return `${from} – ${to}`;
    const sameMonth =
        start.getUTCMonth() === end.getUTCMonth() &&
        start.getUTCFullYear() === end.getUTCFullYear();
    const endOfMonth = new Date(
        Date.UTC(end.getUTCFullYear(), end.getUTCMonth() + 1, 0),
    ).getUTCDate();
    if (
        sameMonth &&
        start.getUTCDate() === 1 &&
        end.getUTCDate() === endOfMonth
    )
        return `${months[start.getUTCMonth()]} ${start.getUTCFullYear()}`;
    return from === to
        ? formatDate(from)
        : `${formatDate(from)} – ${formatDate(to)}`;
}
