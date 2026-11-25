import assert from 'node:assert/strict';
import { test } from 'node:test';
import { authHome, accountPath, allowedRedirect } from '../../resources/js/lib/auth-navigation.ts';
test('each authenticated role has its own portal and account path', () => {
    assert.equal(authHome('driver'), '/driver');
    assert.equal(authHome('user'), '/user');
    assert.equal(authHome('ga'), '/review/design');
    assert.equal(authHome('it'), '/review/design');
    assert.equal(accountPath('driver'), '/driver/account');
    assert.equal(accountPath('user'), '/user/account');
    assert.equal(accountPath('ga'), '/review/account');
    assert.equal(accountPath('it'), '/review/account');
});
test('login return paths stay inside the signed-in role area', () => {
    assert.equal(
        allowedRedirect('/driver/history?month=2026-11', 'driver'),
        '/driver/history?month=2026-11',
    );
    for (const value of [
        null,
        123,
        '//evil.example',
        'https://evil.example',
        '/user',
        '/driver-other',
        '/driver/../user',
        '/driver/%2e%2e/user',
        '/driver\\evil',
        '/driver/\nuser',
    ]) {
        assert.equal(allowedRedirect(value, 'driver'), '/driver');
    }
    assert.equal(allowedRedirect('/review/account', 'user'), '/user');
    assert.equal(allowedRedirect('/review/account', 'it'), '/review/account');
});
