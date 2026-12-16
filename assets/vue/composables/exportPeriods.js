const isoDay = (year, monthIndex, day) => new Date(Date.UTC(year, monthIndex, day)).toISOString().slice(0, 10);

export function exportPeriods(today) {
    const [year, month] = today.split('-').map(Number);
    const monthIndex = month - 1;
    const quarterStart = Math.floor(monthIndex / 3) * 3;

    return {
        lastMonth: { from: isoDay(year, monthIndex - 1, 1), to: isoDay(year, monthIndex, 0) },
        lastQuarter: { from: isoDay(year, quarterStart - 3, 1), to: isoDay(year, quarterStart, 0) },
        thisYear: { from: `${year}-01-01`, to: today },
    };
}
