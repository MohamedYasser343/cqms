import { randomUUID } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { db, login, post, reset } from './helpers.js';

test.beforeEach(() => reset());

const payment = () => ({ amount: 60001, method_id: 2, external_reference: 'CSC411-TEST', request_key: randomUUID() });

async function issuedOrder(page) {
  const order = await post(page, 'service-order', null, {
    collect_now: '0',
    lines: [{ service_id: 1 }],
    customer: { name: 'Test customer', contact: '01000000000' },
    request_key: randomUUID(),
  });
  expect(order.status).toBe(200);
  return order.body.id;
}

test('ATDD-01: an issued service displays its collection limit', async ({ page }) => {
  const order = await test.step('Given an issued order with EGP 600.00 due', async () => {
    await login(page, 'cashier');
    return issuedOrder(page);
  });
  const result = await test.step('When the cashier submits EGP 600.01', () => post(page, 'payment', order, payment()));
  await test.step('Then the response shows the limit and no payment is persisted', async () => {
    expect(result.status).toBe(422);
    expect(result.body.errors.operation).toEqual(['Payment exceeds the current balance due. Maximum: 600.00 EGP.']);
    expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(0);
  });
});

test('ATDD-02: partial checkout displays the limit and rolls back', async ({ page }) => {
  await test.step('Given a cashier and an available service priced at EGP 600.00', () => login(page, 'cashier'));
  const result = await test.step('When the cashier submits a partial payment above the service total', () => post(page, 'service-order', null, {
    collect_now: '2',
    lines: [{ service_id: 1 }],
    customer: { name: 'Test customer', contact: '01000000000' },
    checkout: payment(),
    request_key: randomUUID(),
  }));
  await test.step('Then checkout reports the maximum and saves neither order nor payment', async () => {
    expect(result.status).toBe(422);
    expect(result.body.errors.operation).toEqual(['Payment exceeds the current balance due. Maximum: 600.00 EGP.']);
    expect(db('SELECT COUNT(*) n FROM orders')[0].n).toBe(0);
    expect(db('SELECT COUNT(*) n FROM payments')[0].n).toBe(0);
  });
});

test('ATDD-03: the overpayment limit is available in Arabic', async ({ page }) => {
  const order = await test.step('Given an Arabic checkout session and an issued service', async () => {
    await login(page, 'cashier', 'ar');
    return issuedOrder(page);
  });
  const result = await test.step('When the cashier submits more than the balance due', () => post(page, 'payment', order, payment()));
  await test.step('Then the rejected payment keeps its exact limit in Arabic', async () => {
    expect(result.status).toBe(422);
    expect(result.body.errors.operation).toEqual(['الدفعة أكبر من المبلغ المستحق دلوقتي. الحد الأقصى: 600.00 EGP.']);
  });
});
