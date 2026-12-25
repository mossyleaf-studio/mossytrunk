const isoDay = (year: number, monthIndex: number, day: number): string => new Date(Date.UTC(year, monthIndex, day)).toISOString().slice(0, 10);

export interface ExportPeriod {
    from: string;
    to: string;
}

export function exportPeriods(today: string): { lastMonth: ExportPeriod; lastQuarter: ExportPeriod; thisYear: ExportPeriod } {
    const year = Number(today.slice(0, 4));
    const monthIndex = Number(today.slice(5, 7)) - 1;
    const quarterStart = Math.floor(monthIndex / 3) * 3;

    return {
        lastMonth: { from: isoDay(year, monthIndex - 1, 1), to: isoDay(year, monthIndex, 0) },
        lastQuarter: { from: isoDay(year, quarterStart - 3, 1), to: isoDay(year, quarterStart, 0) },
        thisYear: { from: `${year}-01-01`, to: today },
    };
}
