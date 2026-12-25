import { expect } from '@playwright/test';

/**
 * Apoyo de sesión para las pruebas E2E del Cuadrante 2.
 * Usa las cuentas de PruebasIntegracionSeeder (CC-180), que deben existir en el
 * servidor de pruebas.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Plan de pruebas – CC-135 / CC-154 (B4 Cuadrante 2)
 */

/**
 * Cuentas sembradas por rol y la ruta a la que el sistema envía a cada una al entrar.
 */
export const CUENTAS = {
  administrador: { correo: 'admin@sgco-chayito.local', contrasena: 'Admin1234!', inicio: '/pos' },
  socio: { correo: 'socio@sgco-chayito.local', contrasena: 'Password123!', inicio: '/reportes' },
  cajero: { correo: 'cajero@sgco-chayito.local', contrasena: 'Password123!', inicio: '/caja' },
  mesero: { correo: 'mesero@sgco-chayito.local', contrasena: 'Password123!', inicio: '/pos' },
  cocinero: {
    correo: 'cocinero@sgco-chayito.local',
    contrasena: 'Password123!',
    inicio: '/inventario',
  },
  contadora: {
    correo: 'contadora@sgco-chayito.local',
    contrasena: 'Password123!',
    inicio: '/contabilidad',
  },
};

/**
 * Inicia sesión desde la pantalla de login y espera la vista de inicio del rol.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Administración y Seguridad – Sec 3.5.1 / CC-154
 *
 * @param   {import('@playwright/test').Page} page Página de Playwright.
 * @param   {keyof CUENTAS}                    rol  Rol de la cuenta sembrada.
 * @returns {Promise<void>}
 */
export async function iniciarSesion(page, rol) {
  const cuenta = CUENTAS[rol];

  await page.goto('/login');
  await page.locator('#campo-correo').fill(cuenta.correo);
  await page.locator('#campo-contrasena').fill(cuenta.contrasena);
  await page.locator('#boton-login').click();
  await page.waitForURL(`**${cuenta.inicio}`);

  await expect(page).toHaveURL(new RegExp(`${cuenta.inicio}$`));
}

/**
 * Genera un sufijo único por corrida para no chocar con datos de corridas anteriores.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Plan de pruebas – CC-154
 *
 * @returns {string} Sufijo numérico basado en la hora actual.
 */
export function sufijoUnico() {
  return `${Date.now()}`.slice(-8);
}
