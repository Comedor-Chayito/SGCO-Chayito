import { clsx } from "clsx";
import { twMerge } from "tailwind-merge";

/**
 * Combina clases de Tailwind y resuelve las que entran en conflicto.
 *
 * @autor  alexis
 * @fecha  2026-09-18
 * @módulo Core – RF-ADM-008
 *
 * @param   {...any} inputs Clases, arreglos u objetos condicionales de clases.
 * @returns {string} Cadena final de clases.
 */
export function cn(...inputs) {
  return twMerge(clsx(inputs));
}
