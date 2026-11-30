import { readFileSync } from 'node:fs';
import { test, expect } from '@playwright/test';
import { iniciarSesion } from './apoyo/sesion.js';

/**
 * Pruebas E2E de la exportación del reporte consolidado contra el servidor de pruebas.
 * Descarga el archivo real y revisa que traiga las facturas de ejemplo del seeder (CC-180).
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Reportes – Sec 3.1.3 / US-REP-02 / CC-154 / CC-147
 */

test.describe('Exportación - reporte consolidado', () => {
  test.beforeEach(async ({ page }) => {
    await iniciarSesion(page, 'contadora');
    await page.goto('/reportes/exportar');
    await expect(page.locator('#vista-exportar-reportes')).toBeVisible();
  });

  test('descarga el CSV del mes con la sección de egresos y sus facturas', async ({ page }) => {
    await page.locator('#radio-formato-csv').check();

    const descargaPendiente = page.waitForEvent('download');
    await page.locator('#btn-exportar-reporte').click();
    const descarga = await descargaPendiente;

    expect(descarga.suggestedFilename()).toMatch(/\.csv$/);

    const contenido = readFileSync(await descarga.path(), 'utf8');
    expect(contenido).toContain('Egresos');
    expect(contenido).toContain('IVA crédito fiscal');
    expect(contenido).toContain('CCF-PRUEBA-0001');
  });

  test('descarga el mismo período en Excel', async ({ page }) => {
    await page.locator('#radio-formato-xlsx').check();

    const descargaPendiente = page.waitForEvent('download');
    await page.locator('#btn-exportar-reporte').click();
    const descarga = await descargaPendiente;

    expect(descarga.suggestedFilename()).toMatch(/\.xlsx$/);
  });

  test('un período con la fecha final antes de la inicial no se exporta', async ({ page }) => {
    await page.locator('#input-fecha-desde-exportar').fill('2026-11-20');
    await page.locator('#input-fecha-hasta-exportar').fill('2026-11-10');

    await expect(page.locator('#error-periodo-exportar')).toBeVisible();
  });
});
