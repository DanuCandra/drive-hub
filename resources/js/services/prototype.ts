import { parsePrototypeData } from '../lib/prototype';
import type { PrototypeData } from '../types/prototype';

export const PROTOTYPE_DATA_KEY = 'ast-drivehub.prototype.v5.stage3';
export const PROTOTYPE_ACCOUNT_KEY = 'ast-drivehub.prototype.account.v5';
export const prototypeRepository = {
    read(): PrototypeData {
        return parsePrototypeData(localStorage.getItem(PROTOTYPE_DATA_KEY));
    },
    save(data: PrototypeData): void {
        localStorage.setItem(PROTOTYPE_DATA_KEY, JSON.stringify(data));
    },
};
export const mockDelay = (milliseconds = 350) =>
    new Promise<void>((resolve) => setTimeout(resolve, milliseconds));
