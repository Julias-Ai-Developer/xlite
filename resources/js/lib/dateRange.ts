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

function ordinal(day: number): string {
    const lastTwo = day % 100;
    if (lastTwo >= 11 && lastTwo <= 13) return `${day}th`;
    const suffix =
        day % 10 === 1
            ? 'st'
            : day % 10 === 2
              ? 'nd'
              : day % 10 === 3
                ? 'rd'
                : 'th';
    return `${day}${suffix}`;
}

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
    const startDay = start.getUTCDate();
    const endDay = end.getUTCDate();
    const startMonth = start.getUTCMonth();
    const endMonth = end.getUTCMonth();
    const startYear = start.getUTCFullYear();
    const endYear = end.getUTCFullYear();
    const sameMonth = startMonth === endMonth && startYear === endYear;
    const endOfMonth = new Date(
        Date.UTC(endYear, endMonth + 1, 0),
    ).getUTCDate();
    if (sameMonth && startDay === 1 && endDay === endOfMonth)
        return `${months[startMonth]} ${startYear}`;
    if (from === to)
        return `${ordinal(startDay)} ${months[startMonth].slice(0, 3)} ${startYear}`;
    if (sameMonth)
        return `${ordinal(startDay)} – ${ordinal(endDay)} ${months[endMonth].slice(0, 3)} ${endYear}`;
    const startLabel = `${ordinal(startDay)} ${months[startMonth].slice(0, 3)}${startYear === endYear ? '' : ` ${startYear}`}`;
    return `${startLabel} – ${ordinal(endDay)} ${months[endMonth].slice(0, 3)} ${endYear}`;
}
