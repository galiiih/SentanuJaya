import { test, expect, type Page } from '@playwright/test';

// Focused auth + customer-list smoke coverage. The full keyboard/create/persist/delete
// interaction is exercised in functional.spec.ts to avoid duplicate records and brittle legacy selectors.
async function login(page: Page) {
  await page.goto('/login');
  await page.locator('#login-email').fill('admin@sentanu.local');
  await page.locator('#login-password').fill('password123');
  await page.getByRole('button', { name: 'Login' }).click();
  await expect(page).toHaveURL(/\/dashboard$/, { timeout: 15000 });
}

test.describe('Sentanu Jaya ERP customer master E2E', () => {
  test('customer master view loads for authenticated admin', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();
    await expect(page.getByRole('button', { name: /Tambah Customer/i })).toBeVisible();
    await expect(page.getByText('Daftar Customer')).toBeVisible();
  });

  test('master data includes the Branch tab and opens its list', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    // Guard against accidentally omitting the Branch resource from master navigation.
    const branchTab = page.getByRole('button', { name: 'Cabang', exact: true });
    await expect(branchTab).toBeVisible();
    await branchTab.click();

    await expect(page.getByText('Daftar Cabang')).toBeVisible();
    await expect(page.getByRole('button', { name: /Tambah Cabang/i })).toBeVisible();
  });

  test('master data CSV import blocks invalid rows during preflight', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    const headers = [
      'company_id','code','name','company_name','billing_address','shipping_address',
      'npwp','tax_condition','default_tax_rule_id','payment_terms_days','credit_limit',
      'phone','email','is_active',
    ];
    const csv = [
      headers.join(','),
      ',,Test Customer,,,,,9,,,0,0,invalid-email,TRUE',
    ].join('\r\n');

    await page.locator('input[type="file"]').setInputFiles({
      name: 'invalid-customers.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(csv, 'utf-8'),
    });

    await expect(page.getByText(/code wajib diisi|code is required/i)).toBeVisible();
    await expect(page.getByRole('button', { name: /Konfirmasi Import|Confirm Import/i })).toBeDisabled();
  });

  test('master data exports a valid XLSX template and reads XLSX imports', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    const templateDownload = page.waitForEvent('download');
    await page.getByRole('button', { name: /Template Excel|Excel Template/i }).click();
    const download = await templateDownload;
    expect(download.suggestedFilename()).toBe('sentanu-jaya-customers-template.xlsx');
    const path = await download.path();
    expect(path).toBeTruthy();
    const exported = await (await import('node:fs/promises')).readFile(path!);
    expect(exported.readUInt32LE(0)).toBe(0x04034b50);
    expect(exported.toString('utf8')).toContain('xl/workbook.xml');
    expect(exported.toString('utf8')).toContain('company_name');

    await page.locator('input[type="file"]').setInputFiles({
      name: download.suggestedFilename(),
      mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      buffer: exported,
    });
    await expect(page.getByText(/File harus memiliki header dan minimal satu baris data|File must contain a header and at least one data row/i)).toBeVisible();
  });


  test('customer master list includes records from every API page', async ({ page }) => {
    await login(page);
    const requestedPages: string[] = [];
    await page.route('**/api/v1/customers**', async route => {
      const url = new URL(route.request().url());
      const pageNumber = url.searchParams.get('page') ?? '1';
      requestedPages.push(pageNumber);
      const row = pageNumber === '2'
        ? { id: 'e2e-list-page-2', code: 'E2E-LIST-PAGE-2', name: 'Customer List Page Two' }
        : { id: 'e2e-list-page-1', code: 'E2E-LIST-PAGE-1', name: 'Customer List Page One' };
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { data: [row], last_page: 2 } }),
      });
    });
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();
    await expect(page.getByText('Customer List Page One')).toBeVisible();
    await expect(page.getByText('Customer List Page Two')).toBeVisible();
    expect(new Set(requestedPages)).toEqual(new Set(['1', '2']));
  });

  test('master data export includes every API page in the XLSX file', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    const requestedPages: string[] = [];
    await page.route('**/api/v1/customers**', async route => {
      const url = new URL(route.request().url());
      const pageNumber = url.searchParams.get('page') ?? '1';
      requestedPages.push(pageNumber);
      const row = pageNumber === '2'
        ? { code: 'E2E-EXPORT-PAGE-2', name: 'Customer Export Page Two' }
        : { code: 'E2E-EXPORT-PAGE-1', name: 'Customer Export Page One' };
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { data: [row], last_page: 2 } }),
      });
    });

    const downloadEvent = page.waitForEvent('download');
    await page.getByRole('button', { name: /Export Excel.*Customer/i }).click();
    const download = await downloadEvent;
    expect(download.suggestedFilename()).toBe('sentanu-jaya-customers-export.xlsx');
    expect(requestedPages.sort()).toEqual(['1', '2']);

    const path = await download.path();
    expect(path).toBeTruthy();
    const workbook = await (await import('node:fs/promises')).readFile(path!);
    const xml = workbook.toString('utf8');
    expect(xml).toContain('E2E-EXPORT-PAGE-1');
    expect(xml).toContain('E2E-EXPORT-PAGE-2');
  });

  test('master data export still produces a header-only XLSX when the table is empty', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    await page.route('**/api/v1/customers**', async route => {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: { data: [], last_page: 1 } }),
      });
    });

    const downloadEvent = page.waitForEvent('download');
    await page.getByRole('button', { name: /Export Excel.*Customer/i }).click();
    const download = await downloadEvent;
    expect(download.suggestedFilename()).toBe('sentanu-jaya-customers-export.xlsx');
    const path = await download.path();
    expect(path).toBeTruthy();
    const workbook = await (await import('node:fs/promises')).readFile(path!);
    expect(workbook.toString('utf8')).toContain('company_name');
    expect(workbook.toString('utf8')).not.toContain('E2E-EMPTY-EXPORT');
  });

  test('master data imports a compressed OpenXML workbook with shared strings', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    const fixturePath = new URL('./fixtures/external-compressed-customer.xlsx.base64', import.meta.url);
    const fixtureBase64 = await (await import('node:fs/promises')).readFile(fixturePath, 'utf8');
    const workbook = Buffer.from(fixtureBase64.trim(), 'base64');

    // The independent fixture is ZIP Deflate + sharedStrings, unlike the app's
    // own inline-string/ZIP-Store writer. Assert its compression method explicitly.
    expect(workbook.readUInt16LE(8)).toBe(8);
    await page.locator('input[type="file"]').setInputFiles({
      name: 'external-compressed-customer.xlsx',
      mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      buffer: workbook,
    });

    await expect(page.getByText('EXT-XLSX-001')).toBeVisible();
    await expect(page.getByText('External XLSX Customer')).toBeVisible();
    await expect(page.getByRole('button', { name: /Konfirmasi Import|Confirm Import/i })).toBeEnabled();
  });

  test('master data submits customer import as one atomic batch request', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    const headers = [
      'company_id','code','name','company_name','billing_address','shipping_address',
      'npwp','tax_condition','default_tax_rule_id','payment_terms_days','credit_limit',
      'phone','email','is_active',
    ];
    const values = Array(headers.length).fill('');
    values[1] = 'E2E-BATCH-CUSTOMER';
    values[2] = 'Customer Batch Import';
    const csv = [headers.join(','), values.join(',')].join('\r\n');

    await page.locator('input[type="file"]').setInputFiles({
      name: 'customer-batch-import.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(csv, 'utf-8'),
    });
    const confirmButton = page.getByRole('button', { name: /Konfirmasi Import|Confirm Import/i });
    await expect(confirmButton).toBeEnabled();

    let submittedRows: Record<string, unknown>[] = [];
    await page.route('**/api/v1/master-data/import/customers', async route => {
      submittedRows = route.request().postDataJSON().rows;
      await route.fulfill({
        status: 201,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: { resource: 'customers', created_count: 1, ids: ['e2e-customer-id'] },
          message: 'Master Data imported successfully.',
        }),
      });
    });

    const batchRequest = page.waitForRequest(request =>
      request.method() === 'POST' && request.url().includes('/api/v1/master-data/import/customers')
    );
    await confirmButton.click();
    await batchRequest;

    expect(submittedRows).toHaveLength(1);
    expect(submittedRows[0]).toMatchObject({ code: 'E2E-BATCH-CUSTOMER', name: 'Customer Batch Import' });
    await expect(page.getByText(/Import berhasil: 1 baris tersimpan secara atomik|Import succeeded: 1 rows saved atomically/i)).toBeVisible();
  });

  test('master data keeps import preview and shows failing row after atomic batch rejection', async ({ page }) => {
    await login(page);
    await page.goto('/master');
    await expect(page.getByText('Master Data & Referensi')).toBeVisible();

    const headers = [
      'company_id','code','name','company_name','billing_address','shipping_address',
      'npwp','tax_condition','default_tax_rule_id','payment_terms_days','credit_limit',
      'phone','email','is_active',
    ];
    const values = Array(headers.length).fill('');
    values[1] = 'E2E-BATCH-ROLLBACK';
    values[2] = 'Customer Rollback';
    const csv = [headers.join(','), values.join(',')].join('\r\n');

    await page.locator('input[type="file"]').setInputFiles({
      name: 'customer-batch-rejected.csv',
      mimeType: 'text/csv',
      buffer: Buffer.from(csv, 'utf-8'),
    });

    await page.route('**/api/v1/master-data/import/customers', async route => {
      await route.fulfill({
        status: 422,
        contentType: 'application/json',
        body: JSON.stringify({
          success: false,
          message: 'Import dibatalkan pada baris 3. Tidak ada data yang disimpan.',
          errors: { row: 3, details: { name: ['The name field is required.'] } },
        }),
      });
    });

    await page.getByRole('button', { name: /Konfirmasi Import|Confirm Import/i }).click();
    await expect(page.getByText(/Import dibatalkan pada baris 3/i)).toBeVisible();
    await expect(page.getByText(/Baris data 3/i)).toBeVisible();
    await expect(page.getByText('customer-batch-rejected.csv')).toBeVisible();
    await expect(page.getByRole('button', { name: /Konfirmasi Import|Confirm Import/i })).toBeEnabled();
  });
});
