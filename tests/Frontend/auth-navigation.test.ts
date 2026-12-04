import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
    authHome,
    accountPath,
    allowedRedirect,
    signInDestination,
    isAdminDestination,
} from '../../resources/js/lib/auth-navigation.ts';
test('each authenticated role has its own portal and account path', () => {
    assert.equal(authHome('driver'), '/driver');
    assert.equal(authHome('user'), '/user');
    assert.equal(authHome('ga'), '/admin/ga');
    assert.equal(authHome('it'), '/admin/it');
    assert.equal(authHome('security'), '/admin/security');
    assert.equal(accountPath('driver'), '/driver/akun');
    assert.equal(accountPath('user'), '/user/akun');
    assert.equal(accountPath('ga'), '/admin/ga/account');
    assert.equal(accountPath('it'), '/admin/it/account');
    assert.equal(accountPath('security'), '/admin/security/account');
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
    assert.equal(allowedRedirect('/review/account', 'it'), '/admin/it/account');
});

test('sign-in opens the role home while an explicit valid return path is preserved', () => {
    for (const role of ['driver', 'user', 'ga', 'it', 'security'] as const) {
        const fallback = authHome(role);
        assert.equal(signInDestination(undefined, role), fallback);
        assert.equal(signInDestination('//external.example', role), fallback);
        assert.equal(signInDestination('/driver/../user', role), fallback);
    }
    assert.equal(signInDestination('/user/account', 'driver'), '/driver');
    assert.equal(signInDestination('/driver/account', 'ga'), '/admin/ga');
    assert.equal(
        signInDestination('/driver/history?month=2026-11', 'driver'),
        '/driver/history?month=2026-11',
    );
    assert.equal(signInDestination('/review/account', 'it'), '/admin/it/account');
});

test('admin return paths stay within their role and legacy paths leave the old SPA', () => {
    for (const role of ['it', 'ga', 'security'] as const) {
        assert.equal(signInDestination('/admin/' + role + '/account', role), accountPath(role));
        assert.equal(signInDestination('/review/design', role), authHome(role));
        for (const value of [
            '/admin/' + role + '/../other',
            '/admin/' + role + '/%2e',
            '/admin/' + role + '\\other',
            '/admin/' + role + '-other',
        ]) {
            assert.equal(signInDestination(value, role), authHome(role));
        }
    }
    assert.equal(signInDestination('/admin/it', 'ga'), '/admin/ga');
    assert.equal(signInDestination('/admin/ga/account', 'it'), '/admin/it');
    assert.equal(
        signInDestination('/admin/it/account?from=profile#security', 'it'),
        '/admin/it/account?from=profile#security',
    );
    assert.equal(isAdminDestination('/admin/it'), true);
    assert.equal(isAdminDestination('/admin/ga/account'), true);
    assert.equal(isAdminDestination('/admin/security/account'), true);
    assert.equal(signInDestination('/admin/it/account', 'security'), '/admin/security');
    assert.equal(signInDestination('/admin/security/account', 'it'), '/admin/it');
    assert.equal(isAdminDestination('/driver/account'), false);
    assert.equal(isAdminDestination('/admin/it-other'), false);
});
