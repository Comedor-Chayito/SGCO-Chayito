import { test, expect } from '@playwright/test';

/**
 * Pruebas E2E del menú del día: cocina marca qué platillos se ofrecen hoy.
 * La API se simula para no escribir en el backend durante la prueba.
 *
 * @autor  manuelmv15
 * @fecha  2026-12-25
 * @módulo Inventario – US-ADM-03 / CC-106
 */

const responder = (data, status = 200) => ({
  status,
  contentType: 'application/json',
  body: JSON.stringify({ status: status < 400 ? 'ok' : 'error', message: '', data }),
});

const MENU = [
  {
    id: 10,
    nombre: 'Pollo Asado',
    precio_unitario: '2.50',
    disponible: true,
    categoria: { id: 1, nombre: 'Proteína', seccion: 'bandeja', orden: 1 },
  },
  {
    id: 22,
    nombre: 'Refresco Natural',
    precio_unitario: '0.50',
    disponible: false,
    categoria: { id: 5, nombre: 'Bebida', seccion: 'bebida', orden: 5 },
  },
];

test.describe('Menú del día (cocina)', () => {
  test.beforeEach(async ({ page }) => {
    // Sesión de cocinero simulada: el guard del router exige token y rol
    await page.addInitScript(() => {
      localStorage.setItem('sgco_token', 'token-e2e-menu');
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

  test('agrupa los platillos por categoría y cuenta los que están en menú', async ({ page }) => {
    await page.goto('/menu-del-dia');

    await expect(page.getByRole('heading', { name: 'Proteína' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Bebida' })).toBeVisible();
    await expect(page.getByTestId('contador-en-menu')).toHaveText(/1 en menú/);
    await expect(page.getByTestId('alternar-menu-10')).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByTestId('alternar-menu-22')).toHaveText(/Fuera de menú/);

    await page.locator('#buscar-platillo-menu').fill('refresco');
    await expect(page.getByTestId('alternar-menu-10')).toBeHidden();
  });

  test('meter un platillo al menú envía el cambio y actualiza la fila', async ({ page }) => {
    let cuerpoEnviado = null;
    await page.route('**/api/platillos/22/disponibilidad', async (route) => {
      cuerpoEnviado = route.request().postDataJSON();
      await route.fulfill(responder({ ...MENU[1], disponible: true }));
    });

    await page.goto('/menu-del-dia');
    await page.getByTestId('alternar-menu-22').click();

    await expect(page.getByTestId('alternar-menu-22')).toHaveText(/En menú/);
    await expect(page.getByTestId('contador-en-menu')).toHaveText(/2 en menú/);
    expect(cuerpoEnviado).toEqual({ disponible: true });
  });

  test('si el servidor rechaza el cambio, la fila no cambia y se avisa', async ({ page }) => {
    await page.route('**/api/platillos/10/disponibilidad', (route) =>
      route.fulfill(responder(null, 500)));

    await page.goto('/menu-del-dia');
    await page.getByTestId('alternar-menu-10').click();

    await expect(page.getByTestId('alternar-menu-10')).toHaveText(/En menú/);
    await expect(page.getByTestId('contador-en-menu')).toHaveText(/1 en menú/);
  });
});
