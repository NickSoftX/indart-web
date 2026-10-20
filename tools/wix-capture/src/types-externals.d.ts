declare module "culori" {
  export function parse(input: string): any;
  export function formatHex(color: any): string;
  export function converter(mode: string): (color: any) => any;
  export function differenceCiede2000(): (a: any, b: any) => number;
}
