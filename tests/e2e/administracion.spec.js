import { test, expect } from '@playwright/test';
import { iniciarSesion, sufijoUnico } from './apoyo/sesion.js';

/**
 * Pruebas E2E de administración contra el servidor de pruebas: alta de una cuenta,
 * matriz de permisos y bitácora de auditoría. Crea un usuario real con correo único.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Administración y Seguridad – RF-ADM-008 / US-ADM-01 / US-ADM-04 / CC-154 / CC-178
 */

test.describe('Administración - usuarios, permisos y bitácora', () => {
  test.beforeEach(async ({ page }) => {
    await iniciarSesion(page, 'administrador');
    await page.goto('/admin');
    await expect(page.locator('#vista-admin')).toBeVisible();
  });

  test('crea una cuenta de mesero y la creación queda en la bitácora', async ({ page }) => {
    const sufijo = sufijoUnico();
    const correo = `mesero.e2e.${sufijo}@sgco-chayito.local`;

    await page.getByRole('button', { name: 'Nuevo Usuario' }).click();
    await page.getByPlaceholder('Ej: Juan Pérez').fill(`Mesero E2E ${sufijo}`);
    await page.getByPlaceholder('juan@sgco-chayito.local').fill(correo);
    await page.getByPlaceholder('••••••••').fill('ClaveSegura2026');
    await page.locator('form select').selectOption('mesero');
    await page.getByRole('button', { name: 'Crear Usuario' }).click();

    await page.getByPlaceholder('Buscar por nombre o correo...').fill(correo);
    await expect(page.getByRole('cell', { name: correo })).toBeVisible();

    await page.locator('#tab-admin-bitacora').click();
    await page.getByLabel('Filtrar por acción').selectOption('creado');

    const filaCreacion = page.locator('#tabla-auditoria tbody tr').first();
    await expect(filaCreacion).toContainText('creado');
    await expect(filaCreacion).toContainText('Administrador General');
  });

  test('muestra la matriz de permisos por rol', async ({ page }) => {
    await page.locator('#tab-admin-matriz').click();

    await expect(page.getByText('cobros.procesar').first()).toBeVisible();
  });
});
