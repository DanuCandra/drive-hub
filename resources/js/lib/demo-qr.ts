/** Byte-mode QR v1-L, mask 0, for the short non-sensitive demo identifier only. */
export function demoQrModules(payload: string): boolean[][] {
    if (!/^[\x20-\x7E]{1,17}$/.test(payload))
        throw new Error('ID QR demo harus 1–17 karakter ASCII.');
    const bits: number[] = [];
    const append = (value: number, length: number) => {
        for (let i = length - 1; i >= 0; i--) bits.push((value >>> i) & 1);
    };
    append(4, 4);
    append(payload.length, 8);
    for (const character of payload) append(character.charCodeAt(0), 8);
    append(0, Math.min(4, 152 - bits.length));
    while (bits.length % 8) bits.push(0);
    const data: number[] = [];
    for (let i = 0; i < bits.length; i += 8)
        data.push(bits.slice(i, i + 8).reduce((value, bit) => value * 2 + bit, 0));
    for (let pad = 0; data.length < 19; pad++) data.push(pad % 2 === 0 ? 0xec : 0x11);
    const multiply = (x: number, y: number): number => {
        let value = 0;
        for (let i = 7; i >= 0; i--) {
            value = (value << 1) ^ ((value >>> 7) * 0x11d);
            value ^= ((y >>> i) & 1) * x;
        }
        return value;
    };
    let generator = [1],
        root = 1;
    for (let i = 0; i < 7; i++) {
        const next = Array<number>(generator.length + 1).fill(0);
        generator.forEach((coefficient, index) => {
            next[index] = next[index]! ^ coefficient;
            next[index + 1] = next[index + 1]! ^ multiply(coefficient, root);
        });
        generator = next;
        root = multiply(root, 2);
    }
    const correction = Array<number>(7).fill(0);
    for (const byte of data) {
        const factor = byte ^ correction.shift()!;
        correction.push(0);
        for (let i = 0; i < 7; i++)
            correction[i] = correction[i]! ^ multiply(generator[i + 1]!, factor);
    }
    const codewords = [...data, ...correction];
    const modules = Array.from({ length: 21 }, () => Array<boolean>(21).fill(false));
    const reserved = Array.from({ length: 21 }, () => Array<boolean>(21).fill(false));
    const set = (x: number, y: number, dark: boolean) => {
        if (x >= 0 && x < 21 && y >= 0 && y < 21) {
            modules[y]![x] = dark;
            reserved[y]![x] = true;
        }
    };
    for (const [centerX, centerY] of [
        [3, 3],
        [17, 3],
        [3, 17],
    ] as const) {
        for (let dy = -4; dy <= 4; dy++)
            for (let dx = -4; dx <= 4; dx++) {
                const distance = Math.max(Math.abs(dx), Math.abs(dy));
                set(centerX + dx, centerY + dy, distance !== 2 && distance !== 4);
            }
    }
    for (let i = 8; i < 13; i++) {
        set(6, i, i % 2 === 0);
        set(i, 6, i % 2 === 0);
    }
    // Fixed L/mask-0 format bits (BCH and format mask included).
    const format = 0x77c4;
    const bit = (index: number) => ((format >>> index) & 1) !== 0;
    for (let i = 0; i <= 5; i++) set(8, i, bit(i));
    set(8, 7, bit(6));
    set(8, 8, bit(7));
    set(7, 8, bit(8));
    for (let i = 9; i < 15; i++) set(14 - i, 8, bit(i));
    for (let i = 0; i < 8; i++) set(20 - i, 8, bit(i));
    for (let i = 8; i < 15; i++) set(8, 6 + i, bit(i));
    set(8, 13, true);
    let dataIndex = 0;
    for (let right = 20; right >= 1; right -= 2) {
        if (right === 6) right = 5;
        for (let vertical = 0; vertical < 21; vertical++) {
            const y = ((right + 1) & 2) === 0 ? 20 - vertical : vertical;
            for (let column = 0; column < 2; column++) {
                const x = right - column;
                if (reserved[y]![x]) continue;
                const dark = ((codewords[dataIndex >>> 3]! >>> (7 - (dataIndex & 7))) & 1) !== 0;
                modules[y]![x] = dark !== ((x + y) % 2 === 0);
                dataIndex++;
            }
        }
    }
    return modules;
}
