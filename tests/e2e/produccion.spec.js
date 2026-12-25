import { test, expect } from '@playwright/test';

/**
 * Pruebas E2E de la producción del día: cocina registra lotes del menú de hoy.
 * La API se simula para no escribir en el backend durante la prueba.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – RF-INV-003
 */

const responder = (data, status = 200, extra = {}) => ({
  status,
  contentType: 'application/json',
  body: JSON.stringify({ status: status < 400 ? 'ok' : 'error', message: '', data, ...extra }),
});

const MENU = [
  { id: 10, nombre: 'Pollo Asado', precio_unitario: '2.50', disponible: true, categoria: null },
  { id: 11, nombre: 'Pescado Frito', precio_unitario: '3.50', disponible: false, categoria: null },
];

const LOTE_PREVIO = {
  id: 1,
  platillo_id: 10,
  porciones: 15,
  created_at: '2026-12-25T16:05:00Z',
  platillo: { id: 10, nombre: 'Pollo Asado' },
  usuario: { id: 3, name: 'Cocina E2E' },
};

test.describe('Producción del día (cocina)', () => {
  test.beforeEach(async ({ page }) => {
    // Sesión de cocinero simulada: el guard del router exige token y rol
    await page.addInitScript(() => {
      localStorage.setItem('sgco_token', 'token-e2e-produccion');
      localStorage.setItem(
        'sgco_usuario',
        JSON.stringify({ id: 3, name: 'Cocina E2E', rol: 'cocinero' }),
      );
    });
    await page.route('**/api/auth/usuario', (route) => route.fulfill(responder({
      id: 3, name: 'Cocina E2E', rol: 'cocinero', roles: [{ name: 'cocinero' }],
    })));
    await page.route('**/api/menu-del-dia', (route) => route.fulfill(responder(MENU)));
  });

  test('solo ofrece el menú de hoy y registra un lote', async ({ page }) => {
    let cuerpoEnviado = null;
    await page.route('**/api/producciones-cocina', async (route) => {
      if (route.request().method() === 'GET') return route.fulfill(responder([LOTE_PREVIO]));

      cuerpoEnviado = route.request().postDataJSON();
      return route.fulfill(responder(
        { ...LOTE_PREVIO, id: 2, porciones: 20 },
        201,
        { message: 'Lote registrado: 20 porciones de Pollo Asado.' },
      ));
    });

    await page.goto('/produccion');
    await expect(page.getByText('Producidas hoy: 15')).toBeVisible();
    await expect(page.getByText('Pescado Frito')).toBeHidden();

    await expect(page.getByTestId('registrar-lote-10')).toBeDisabled();
    await page.locator('#porciones-10').fill('20');
    await page.getByTestId('registrar-lote-10').click();

    await expect(page.getByText('Lote registrado: 20 porciones de Pollo Asado.')).toBeVisible();
    await expect(page.getByText('Producidas hoy: 35')).toBeVisible();
    await expect(page.getByTestId('lotes-de-hoy').getByRole('listitem')).toHaveCount(2);
    expect(cuerpoEnviado).toEqual({ platillo_id: 10, porciones: 20 });
  });

  test('si falta un insumo muestra el faltante y no suma porciones', async ({ page }) => {
    const faltante = 'Falta Pollo en piezas: el lote necesita 6 kg y Cocina tiene 5 kg. '
      + 'Pide una requisición.';
    await page.route('**/api/producciones-cocina', (route) => {
      if (route.request().method() === 'GET') return route.fulfill(responder([]));
      return route.fulfill(responder(null, 422, { errors: { porciones: [faltante] } }));
    });

    await page.goto('/produccion');
    await page.locator('#porciones-10').fill('30');
    await page.getByTestId('registrar-lote-10').click();

    await expect(page.getByTestId('faltantes-10')).toContainText(faltante);
    await expect(page.getByText('Producidas hoy: 0')).toBeVisible();
  });
});
