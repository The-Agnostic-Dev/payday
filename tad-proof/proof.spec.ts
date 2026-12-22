import { test, expect } from '@playwright/test';

async function signIn(page: any) {
  await page.goto('/login');
  await page.getByLabel('Email').fill('bisi@adunnifoods.ng');
  await page.getByLabel('Password').fill('payday2026');
  await page.getByRole('button', { name: 'Log in' }).click();
  await expect(page.getByRole('link', { name: 'Payroll', exact: true })).toBeVisible();
}

async function openLatestApprovedPayroll(page: any) {
  await page.goto('/payroll');
  const approvedRow = page.locator('table[data-testid="runs"] tbody tr', { hasText: 'Approved' }).first();
  await expect(approvedRow).toBeVisible();
  await approvedRow.getByRole('link', { name: 'Open' }).click();
  await expect(page.getByRole('heading', { name: /^Payroll for / })).toBeVisible();
}

async function downloadCsv(page: any): Promise<string> {
  const downloadPromise = page.waitForEvent('download');
  await page.getByRole('link', { name: 'Download summary (CSV)' }).click();
  const download = await downloadPromise;
  const stream = await download.createReadStream();
  if (!stream) throw new Error('CSV download had no stream');
  let csv = '';
  for await (const chunk of stream) {
    csv += chunk.toString();
  }
  return csv;
}

function parseAmount(text: string): number {
  return Number(text.replace(/[^0-9.-]/g, ''));
}

function csvRows(csv: string): string[][] {
  const newline = String.fromCharCode(10);
  const carriage = String.fromCharCode(13);
  return csv
    .trim()
    .split(newline)
    .map(line => (line.endsWith(carriage) ? line.slice(0, -1) : line))
    .map(line => line.split(','));
}

test('Done when 1: The exported October CSV contains a row for Segun Adebayo with 14 days of pay and the correct pay amount.', async ({ page }) => {
  await signIn(page);
  await openLatestApprovedPayroll(page);

  const segunRow = page.locator('tr[data-staff="Segun Adebayo"]');
  await expect(segunRow).toBeVisible();
  const pageBasic = parseAmount(await segunRow.locator('td.basic').innerText());
  const pageGross = parseAmount(await segunRow.locator('td.gross').innerText());
  const pageNet = parseAmount(await segunRow.locator('td.net').innerText());

  const csv = await downloadCsv(page);
  const rows = csvRows(csv);
  const segun = rows.find(row => row[1] === 'Segun Adebayo');
  if (!segun) throw new Error('Segun Adebayo is missing from the CSV');

  const [daysPaid, daysInMonth] = segun[5].split('/');
  expect(Number(daysPaid)).toBe(14);
  expect(Number(daysInMonth)).toBeGreaterThan(27);

  expect(parseAmount(segun[6])).toBeCloseTo(pageBasic, 2);
  expect(parseAmount(segun[9])).toBeCloseTo(pageGross, 2);
  expect(parseAmount(segun[13])).toBeCloseTo(pageNet, 2);
});

test('Done when 2: The total sum shown at the bottom of the October CSV matches the total displayed on the October payroll page.', async ({ page }) => {
  await signIn(page);
  await openLatestApprovedPayroll(page);

  const pageNetTotal = parseAmount(await page.locator('table[data-testid="payslips"] tfoot .net-total').innerText());
  const pageGrossTotal = parseAmount(await page.locator('table[data-testid="payslips"] tfoot th.num').nth(1).innerText());

  const csv = await downloadCsv(page);
  const rows = csvRows(csv);
  const total = rows.find(row => row[1] === 'TOTAL');
  if (!total) throw new Error('The CSV is missing its TOTAL row');

  expect(parseAmount(total[9])).toBeCloseTo(pageGrossTotal, 2);
  expect(parseAmount(total[13])).toBeCloseTo(pageNetTotal, 2);
});
