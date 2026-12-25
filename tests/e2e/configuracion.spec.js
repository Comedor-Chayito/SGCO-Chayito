import { test, expect } from '@playwright/test';
import { iniciarSesion, sufijoUnico } from './apoyo/sesion.js';

/**
 * Pruebas E2E del panel de configuración contra el servidor de pruebas: catálogos de
 * platillos, categorías de platillo, mesas y subcategorías de egreso. Crea una subcategoría real con nombre único.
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

  test('muestra las categorías de platillo con su sección del POS', async ({ page }) => {
    await page.getByRole('button', { name: /^Categorías de platillo/ }).click();
    const panel = page.locator('#panel-catalogo-categorias');

    await expect(panel).toBeVisible();
    await expect(panel.getByRole('row', { name: /Bebida.*Bebidas/ })).toBeVisible();
    await expect(panel.getByRole('row', { name: /Proteína.*Armar bandeja/ })).toBeVisible();
  });

  test('el formulario de platillo pide la categoría y la muestra en la tabla', async ({ page }) => {
    const panel = page.locator('#panel-catalogo-platillos');
    await expect(panel.getByRole('row', { name: /Refresco Natural/ })).toContainText('Bebida');

    await panel.getByRole('button', { name: 'Nuevo platillo' }).click();
    const categoria = page.locator('#platillo-categoria');
    await expect(categoria).toHaveValue('');
    await expect(categoria.locator('option', { hasText: 'Bebida' })).toHaveCount(1);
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
