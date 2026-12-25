import { test, expect } from '@playwright/test';

/**
 * Pruebas E2E de la pantalla de caja: formulario de retiros y métodos de pago (US-POS-03).
 * No confirman cobros ni registran retiros, para no alterar los datos de la base.
 *
 * @autor  manuelmv15
 * @fecha  2026-10-14
 * @módulo POS – US-POS-03 / RF-POS-002 (CC-38)
 */

/**
 * Inicia sesión como cajero con el usuario del seeder; la caja es su vista de inicio.
 *
 * @autor  manuelmv15
 * @fecha  2026-10-14
 * @módulo POS – US-POS-03 / RF-POS-002 (CC-38) / RF-ADM-008 (CC-86)
 *
 * @param   {import('@playwright/test').Page} page Página de Playwright.
 * @returns {Promise<void>}
 */
async function entrarComoCajeroACaja(page) {
  await page.goto('/login');
  await page.locator('#campo-correo').fill('cajero@sgco-chayito.local');
  await page.locator('#campo-contrasena').fill('Password123!');
  await page.locator('#boton-login').click();
  await page.waitForURL('**/caja');

  await expect(page.locator('#vista-pantalla-cobro')).toBeVisible();
}

test.describe('Caja - retiros y métodos de pago', () => {
  test.beforeEach(async ({ page }) => {
    await entrarComoCajeroACaja(page);
  });

  test('el monto del retiro no muestra más de 2 decimales al teclear', async ({ page }) => {
    await page.locator('#btn-abrir-retiros').click();
    const campoMonto = page.locator('#campo-monto');

    await campoMonto.pressSequentially('3.33333');
    await expect(campoMonto).toHaveValue('3.33');

    await campoMonto.fill('');
    await campoMonto.pressSequentially('12a.5.55');
    await expect(campoMonto).toHaveValue('12.55');
  });

  test('con tarjeta o transferencia no se pide monto ni se muestra cambio', async ({ page }) => {
    // Solo los botones de cuenta: el menú lateral de la app también es un <aside>
    const primeraComanda = page.locator('aside button', { hasText: /Orden #\d+/ }).first();
    // La lista carga en segundo plano: se espera un momento antes de decidir si hay cuentas
    await primeraComanda.waitFor({ timeout: 5000 }).catch(() => {});
    test.skip(!(await primeraComanda.isVisible()), 'No hay cuentas abiertas para cobrar');

    await primeraComanda.click();
    await expect(page.locator('#monto-recibido')).toBeVisible();

    await page.locator('#btn-metodo-tarjeta').click();
    await expect(page.locator('#monto-recibido')).toBeHidden();
    await expect(page.getByText('Se cobra el total exacto, sin cambio')).toBeVisible();
    await expect(page.locator('#btn-confirmar-cobro')).toBeEnabled();

    await page.locator('#btn-metodo-transferencia').click();
    await expect(page.locator('#monto-recibido')).toBeHidden();

    await page.locator('#btn-metodo-efectivo').click();
    await expect(page.locator('#monto-recibido')).toBeVisible();
  });

  test('el formulario de saldo inicial calcula el total en tiempo real por denominación (CC-39)', async ({ page }) => {
    await page.locator('#btn-abrir-saldo-inicial').click();
    await expect(page.locator('#formulario-saldo-inicial')).toBeVisible();

    // Esperar a que el panel termine de consultar la apertura: muestra el conteo o el estado
    const estadoCaja = page.locator('#estado-caja');
    const btnInc20 = page.locator('#btn-incrementar-20');
    await expect(estadoCaja.or(btnInc20)).toBeVisible();

    // Si ya existe apertura del día, el formulario muestra la información de apertura inalterable
    if (await estadoCaja.isVisible()) {
      await expect(estadoCaja).toHaveText(/Caja (Abierta|Cerrada)/);
      await expect(page.getByText('Desglose de Denominaciones Registrado')).toBeVisible();
      return;
    }

    // Probar incremento de billetes de $20 y $10
    await btnInc20.click();
    await btnInc20.click(); // 2 * $20 = $40

    const input10 = page.locator('#input-cantidad-10');
    await input10.fill('1'); // 1 * $10 = $10

    // Verificar que el total se actualice a $50.00
    await expect(page.getByText('$50.00').first()).toBeVisible();

    // Probar botón de poner a cero
    await page.locator('#btn-reiniciar-conteo').click();
    await expect(page.getByText('$0.00').first()).toBeVisible();
  });

  test('la pantalla de cobro tiene acceso al reporte de cierre de caja y se muestra correctamente (CC-42)', async ({ page }) => {
    await page.locator('#btn-ir-cierre-caja').click();
    await page.waitForURL('**/caja/cierre');
    await expect(page.locator('#vista-reporte-cierre')).toBeVisible();
    await expect(page.getByText('Cierre Diario y Cuadre de Caja')).toBeVisible();

    // Probar cambio a la pestaña de historial
    await page.locator('#tab-historial').click();
    await expect(page.getByText('Historial de Cierres de Turno')).toBeVisible();

    // Regresar a pestaña de reporte
    await page.locator('#tab-reporte').click();
    await expect(page.locator('#tab-reporte')).toBeVisible();
  });
});


test.describe('Caja - comprobante junto a la lista de cuentas', () => {
  const responder = (data, status = 200) => ({
    status,
    contentType: 'application/json',
    body: JSON.stringify({ status: 'ok', message: '', data }),
  });

  const CUENTAS = [
    {
      id: 23,
      canal: 'mesa',
      estado: 'pendiente',
      subtotal: '0.50',
      mesa: { id: 3, numero: 3 },
      usuario: { id: 2, name: 'Mesero E2E' },
      detalles: [
        { id: 1, cantidad: 1, precio_unitario: '0.50', platillo: { nombre: 'Ensalada Fresca' } },
      ],
    },
    {
      id: 22,
      canal: 'mesa',
      estado: 'pendiente',
      subtotal: '1.10',
      mesa: { id: 1, numero: 1 },
      usuario: { id: 2, name: 'Mesero E2E' },
      detalles: [
        { id: 2, cantidad: 2, precio_unitario: '0.55', platillo: { nombre: 'Tortillas' } },
      ],
    },
  ];

  test.beforeEach(async ({ page }) => {
    // Sesión de cajero simulada y API de caja simulada: no se cobra nada real
    await page.addInitScript(() => {
      localStorage.setItem('sgco_token', 'token-e2e-caja');
      localStorage.setItem(
        'sgco_usuario',
        JSON.stringify({ id: 4, name: 'Cajero E2E', rol: 'cajero' }),
      );
    });
    await page.route('**/api/auth/usuario', (route) => route.fulfill(responder({
      id: 4, name: 'Cajero E2E', rol: 'cajero', roles: [{ name: 'cajero' }],
    })));
    // Turno abierto hoy: la fecha local del navegador es la misma que la del turno
    const hoy = new Date().toLocaleDateString('en-CA');
    await page.route('**/api/aperturas-caja/turno*', (route) => route.fulfill(responder({
      fecha: hoy,
      turno: { id: 1, fecha: hoy, saldo_inicial: '20.00', usuario: { id: 4, name: 'Cajero E2E' } },
      dia_cerrado: false,
      turno_anterior: null,
    })));
  });

  test('al cobrar muestra el comprobante y la lista sigue a la izquierda', async ({ page }) => {
    let cobrada = false;
    await page.route(
      (url) => url.pathname.endsWith('/api/comandas')
        && url.searchParams.get('estado') === 'abiertas',
      (route) => route.fulfill(responder(cobrada ? CUENTAS.slice(1) : CUENTAS)),
    );
    await page.route('**/api/cobros', (route) => {
      cobrada = true;
      return route.fulfill(responder({
        id: 6,
        total: '0.50',
        monto_recibido: '0.50',
        cambio: '0.00',
        metodo_pago: 'tarjeta',
        created_at: '2026-12-25T21:01:00Z',
        usuario: { id: 4, name: 'Cajero E2E' },
        comanda: CUENTAS[0],
      }, 201));
    });

    await page.goto('/caja');
    await page.locator('aside button', { hasText: 'Orden #23' }).click();
    await page.locator('#btn-metodo-tarjeta').click();
    await page.locator('#btn-confirmar-cobro').click();

    await expect(page).toHaveURL(/\/caja$/);
    const comprobante = page.locator('#panel-comprobante');
    await expect(comprobante).toContainText('Cobro registrado');
    await expect(comprobante.locator('#ticket-imprimible')).toContainText('#6');
    await expect(comprobante.locator('#ticket-imprimible')).toContainText('Ensalada Fresca');

    // La lista sigue visible y ya no trae la cuenta cobrada
    await expect(page.locator('aside button', { hasText: 'Orden #22' })).toBeVisible();
    await expect(page.locator('aside button', { hasText: 'Orden #23' })).toBeHidden();

    await page.locator('#btn-siguiente-cobro').click();
    await expect(comprobante).toBeHidden();
    await expect(page.getByText('Selecciona una comanda')).toBeVisible();
  });

  test('elegir otra cuenta reemplaza el comprobante por su pre-cuenta', async ({ page }) => {
    await page.route(
      (url) => url.pathname.endsWith('/api/comandas')
        && url.searchParams.get('estado') === 'abiertas',
      (route) => route.fulfill(responder(CUENTAS)),
    );
    await page.route('**/api/cobros', (route) => route.fulfill(responder({
      id: 7, total: '0.50', monto_recibido: '0.50', cambio: '0.00', metodo_pago: 'tarjeta',
      created_at: '2026-12-25T21:01:00Z', comanda: CUENTAS[0],
    }, 201)));

    await page.goto('/caja');
    await page.locator('aside button', { hasText: 'Orden #23' }).click();
    await page.locator('#btn-metodo-tarjeta').click();
    await page.locator('#btn-confirmar-cobro').click();
    await expect(page.locator('#panel-comprobante')).toBeVisible();

    await page.locator('aside button', { hasText: 'Orden #22' }).click();
    await expect(page.locator('#panel-comprobante')).toBeHidden();
    await expect(page.getByText('Pre-cuenta')).toBeVisible();
  });
});
