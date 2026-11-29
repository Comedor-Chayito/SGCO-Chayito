import { test, expect } from '@playwright/test';
import { iniciarSesion, sufijoUnico } from './apoyo/sesion.js';

/**
 * Pruebas E2E del panel de configuración contra el servidor de pruebas: catálogos de
 * platillos, mesas y subcategorías de egreso. Crea una subcategoría real con nombre único.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Administración – US-ADM-03 / CC-103 / CC-154 / CC-179
 */

test.describe('Configuración - catálogos', () => {
  test.beforeEach(async ({ page }) => {
    await iniciarSesion(page, 'administrador');
    await page.goto('/configuracion');
    await expect(page.locator('#vista-configuracion')).toBeVisible();
  });

  test('lista los platillos sembrados con su precio', async ({ page }) => {
    const panel = page.locator('#panel-catalogo-platillos');

    await expect(panel).toBeVisible();
    await expect(panel).toContainText('Pollo Asado');
  });

  test('muestra el catálogo de mesas', async ({ page }) => {
    await page.getByRole('button', { name: /^Mesas/ }).click();

    await expect(page.locator('#panel-catalogo-mesas')).toBeVisible();
  });

  test('crea una subcategoría de egreso y aparece en la tabla', async ({ page }) => {
    const nombre = `Gas E2E ${sufijoUnico()}`;

    await page.getByRole('button', { name: /^Subcategorías de egreso/ }).click();
    const panel = page.locator('#panel-catalogo-subcategorias');
    await expect(panel).toBeVisible();

    await panel.getByRole('button', { name: 'Nueva subcategoría' }).click();
    await page.locator('#subcategoria-nombre').fill(nombre);
    await page.getByRole('dialog').getByRole('button', { name: 'Guardar' }).click();

    await expect(panel.getByRole('cell', { name: nombre })).toBeVisible();
  });

  test('el mesero no puede abrir la configuración', async ({ page, context }) => {
    await context.clearCookies();
    await page.evaluate(() => localStorage.clear());

    await iniciarSesion(page, 'mesero');
    await page.goto('/configuracion');
    await expect(page).toHaveURL(/\/pos$/);
  });
});
