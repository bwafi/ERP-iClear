const fs = require('node:fs');
const { test } = require('node:test');
const assert = require('node:assert/strict');

const VIEW = 'app/Views/transaksi/penjualan.php';

function helper() {
  const source = fs.readFileSync(VIEW, 'utf8');
  const match = source.match(
    /\/\/ nominalGantiMetode:start([\s\S]*?)\/\/ nominalGantiMetode:end/
  );
  if (!match) {
    return null;
  }

  return new Function(`${match[1]}; return nominalGantiMetode;`)();
}

test('helper nominalGantiMetode tersedia di view', () => {
  assert.ok(helper(), 'nominalGantiMetode belum ada di ' + VIEW);
});

test('Tunai ke Transfer memindahkan nominal tunai ke bank', () => {
  const h = helper();
  assert.ok(h);
  assert.deepEqual(h('tunai', 'transfer', 370000, [0]), { tunai: 0, bank: 370000 });
});

test('Transfer ke Tunai memindahkan total nominal bank ke tunai', () => {
  const h = helper();
  assert.ok(h);
  assert.deepEqual(h('transfer', 'tunai', 0, [370000]), { tunai: 370000, bank: 0 });
});

test('Tunai+Transfer ke Transfer menggabungkan tunai dan bank', () => {
  const h = helper();
  assert.ok(h);
  assert.deepEqual(h('tunai_transfer', 'transfer', 100000, [270000]), { tunai: 0, bank: 370000 });
});

test('Tunai+Transfer ke Tunai menggabungkan tunai dan bank', () => {
  const h = helper();
  assert.ok(h);
  assert.deepEqual(h('tunai_transfer', 'tunai', 100000, [270000]), { tunai: 370000, bank: 0 });
});

test('Tunai ke Tunai+Transfer tidak memindahkan nominal', () => {
  const h = helper();
  assert.ok(h);
  assert.deepEqual(h('tunai', 'tunai_transfer', 370000, [0]), { tunai: 370000, bank: 0 });
});

test('Transfer ke Tunai+Transfer tidak memindahkan nominal', () => {
  const h = helper();
  assert.ok(h);
  assert.deepEqual(h('transfer', 'tunai_transfer', 0, [370000]), { tunai: 0, bank: 370000 });
});

test('Metode sama tidak mengubah nominal', () => {
  const h = helper();
  assert.ok(h);
  assert.deepEqual(h('transfer', 'transfer', 0, [370000]), { tunai: 0, bank: 370000 });
});
