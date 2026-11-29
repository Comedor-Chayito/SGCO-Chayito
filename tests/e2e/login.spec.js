import { test, expect } from '@playwright/test';
import { CUENTAS, iniciarSesion } from './apoyo/sesion.js';

/**
 * Pruebas E2E del inicio de sesión contra el servidor de pruebas (sin respuestas simuladas).
 * Recorre el BPMN de seguridad desde la interfaz: login → rol → vista permitida o redirección.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Administración y Seguridad – Sec 3.5.1 / RF-ADM-008 / CC-154 / CC-178
 */

test.describe('Login - acceso por rol', () => {
  test('credenciales incorrectas muestran el error y no entran', async ({ page }) => {
    await page.goto('/login');
    await page.locator('#campo-correo').fill(CUENTAS.cajero.correo);
    await page.locator('#campo-contrasena').fill('ClaveIncorrecta1');
    await page.locator('#boton-login').click();

    const errorCredenciales = page.getByText('Las credenciales no coinciden con ningún registro.');
    await expect(errorCredenciales).toBeVisible();
    await expect(page).toHaveURL(/\/login$/);
  });

  for (const rol of Object.keys(CUENTAS)) {
    test(`el rol ${rol} entra a su vista de inicio`, async ({ page }) => {
      await iniciarSesion(page, rol);
    });
  }

  test('una ruta sin permiso devuelve al usuario a su vista de inicio', async ({ page }) => {
    await iniciarSesion(page, 'mesero');

    await page.goto('/admin');
    await expect(page).toHaveURL(/\/pos$/);

    await page.goto('/contabilidad');
    await expect(page).toHaveURL(/\/pos$/);
  });

  test('sin sesión una vista protegida manda al login', async ({ page }) => {
    await page.goto('/configuracion');
    await expect(page).toHaveURL(/\/login$/);
  });
});
