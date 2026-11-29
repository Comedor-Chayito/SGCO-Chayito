import { test, expect } from '@playwright/test';
import { iniciarSesion, sufijoUnico } from './apoyo/sesion.js';

/**
 * Pruebas E2E de contabilidad contra el servidor de pruebas: carga rápida de una factura
 * y desglose de IVA crédito fiscal en pantalla. Registra un egreso real con comprobante único.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Contabilidad – RF-CON-005 / RF-CON-006 / CC-154 / CC-147
 */

test.describe('Contabilidad - carga de egresos con IVA', () => {
  test.beforeEach(async ({ page }) => {
    await iniciarSesion(page, 'contadora');
    await expect(page.locator('#vista-contabilidad')).toBeVisible();
  });

  test('registra una factura de $113.00 y muestra neto $100.00 e IVA $13.00', async ({ page }) => {
    const comprobante = `CCF-E2E-${sufijoUnico()}`;

    const formulario = page.locator('#formulario-egreso');
    await formulario.getByRole('radio', { name: 'Carnes', exact: true }).click();
    await page.locator('#campo-proveedor').fill('Proveedor de prueba E2E');
    await page.locator('#campo-comprobante').fill(comprobante);
    await page.locator('#campo-monto').fill('113.00');
    await page.locator('#boton-registrar-egreso').click();

    const confirmacion = page.locator('#confirmacion-egreso');
    await expect(confirmacion).toBeVisible();
    await expect(confirmacion).toContainText(comprobante);
    await expect(confirmacion).toContainText('100.00');
    await expect(confirmacion).toContainText('13.00');
  });

  test('sin subcategoría el botón de guardar queda deshabilitado', async ({ page }) => {
    await page.locator('#campo-proveedor').fill('Proveedor de prueba E2E');
    await page.locator('#campo-comprobante').fill(`CCF-E2E-${sufijoUnico()}`);
    await page.locator('#campo-monto').fill('50.00');

    await expect(page.locator('#boton-registrar-egreso')).toBeDisabled();

    const formulario = page.locator('#formulario-egreso');
    await formulario.getByRole('radio', { name: 'Gas', exact: true }).click();
    await expect(page.locator('#boton-registrar-egreso')).toBeEnabled();
    await expect(page.locator('#confirmacion-egreso')).toBeHidden();
  });

  test('la contadora no entra al dashboard gerencial', async ({ page }) => {
    await page.goto('/reportes');
    await expect(page).toHaveURL(/\/contabilidad$/);
  });
});
