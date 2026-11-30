import { readFileSync } from 'node:fs';
import { defineConfig, devices } from '@playwright/test';

/**
 * Configuración de Playwright para pruebas E2E de SGCO-Chayito.
 * Corre contra el servidor de pruebas (Docker/Sail). La URL sale de la variable APP_URL;
 * si no viene en el entorno, se lee del .env del proyecto (CC-135).
 *
 * Documentación: https://playwright.dev/docs/test-configuration
 */

/**
 * Obtiene la URL del servidor de pruebas: primero APP_URL del entorno, luego la del .env.
 * Playwright no carga el .env por sí solo; sin esto apuntaba a http://localhost sin puerto.
 *
 * @autor  Cristian Alexis Ventura Ventura
 * @fecha  2026-11-29
 * @módulo Plan de pruebas – CC-135 (B4 Cuadrante 2)
 *
 * @returns {string} URL base del servidor de pruebas.
 */
function obtenerUrlServidor() {
  if (process.env.APP_URL) return process.env.APP_URL;

  try {
    const lineaUrl = readFileSync(new URL('./.env', import.meta.url), 'utf8')
      .split('\n')
      .find((linea) => linea.startsWith('APP_URL='));

    if (lineaUrl) return lineaUrl.slice('APP_URL='.length).trim().replace(/^["']|["']$/g, '');
  } catch {
    // Sin .env (por ejemplo en CI) se usa el valor por defecto
  }

  return 'http://localhost';
}

export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 1 : undefined,
  reporter: [
    ['html', { outputFolder: 'tests/e2e/playwright-report', open: 'never' }],
    ['list'],
  ],
  use: {
    baseURL: obtenerUrlServidor(),
    launchOptions: process.env.PLAYWRIGHT_EXECUTABLE_PATH
      ? { executablePath: process.env.PLAYWRIGHT_EXECUTABLE_PATH }
      : undefined,
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
    video: process.env.PLAYWRIGHT_NO_VIDEO === 'true' ? 'off' : 'retain-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
});
