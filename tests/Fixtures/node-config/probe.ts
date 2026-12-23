// Proves that node/tsconfig.base.json loads and that strict mode applies.
export const configSmoke: number = 1;

// @ts-expect-error The base relies on TypeScript's strict default, so a base or compiler that turns it off fails the smoke.
export const strictProbe: string = null;
