import { addExpense, receiveDonation, removeDonation, removeExpense, reviseExpense } from '../infrastructure/api/events.ts';

export function useEventMoney() {
    return { addExpense, reviseExpense, removeExpense, receiveDonation, removeDonation };
}
