/** Presentation of the expense categories, shared by the finance pages. */
import { ExpenseCategory } from '~/types/finance'

export const expenseCategoryLabel = {
  [ExpenseCategory.FieldRental]: 'Aluguel do campo',
  [ExpenseCategory.Meat]: 'Carne',
  [ExpenseCategory.Drinks]: 'Bebida',
  [ExpenseCategory.Charcoal]: 'Carvão',
  [ExpenseCategory.Bread]: 'Pão',
  [ExpenseCategory.Sauces]: 'Molhos e temperos',
  [ExpenseCategory.Disposables]: 'Descartáveis',
  [ExpenseCategory.Other]: 'Outras',
} as const satisfies Record<ExpenseCategory, string>

/** Every category, then the absence of one, to choose from. */
export const expenseCategoryItems = [
  ...Object.values(ExpenseCategory).map((value) => ({ label: expenseCategoryLabel[value], value })),
  { label: 'Sem categoria', value: 'none' as const },
]
