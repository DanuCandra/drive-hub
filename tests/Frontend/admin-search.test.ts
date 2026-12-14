import assert from 'node:assert/strict';
import { test } from 'node:test';
import { SEARCH_GROUP_LABELS, searchGroupLabel } from '../../resources/js/admin-search.js';

test('every admin navigation group resolves to an Indonesian search heading', () => {
    for (const [group, label] of [
        ['workspace', 'Utama'],
        ['operational', 'Operasional'],
        ['master', 'Master Data'],
        ['report', 'Laporan'],
        ['system', 'Sistem'],
        ['audit', 'Audit Log'],
        ['configuration', 'Pengaturan'],
        ['personal', 'Akun'],
    ]) {
        assert.equal(SEARCH_GROUP_LABELS[group], label);
        assert.equal(searchGroupLabel(group), label);
    }
});

test('unknown navigation groups fall back safely instead of returning undefined', () => {
    assert.equal(searchGroupLabel('unknown'), 'Lainnya');
    assert.equal(searchGroupLabel(undefined), 'Lainnya');
});
