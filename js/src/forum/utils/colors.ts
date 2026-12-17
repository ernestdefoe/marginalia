/** The colours a reader can pick, in toolbar order. Shades live in less/forum.less. */
export const COLORS = ['yellow', 'green', 'blue', 'pink', 'purple'] as const;

export type Color = (typeof COLORS)[number];

/** What new marks get until the reader picks something else. */
let last: Color = 'yellow';

export function lastColor(): Color {
  return last;
}

export function rememberColor(color: Color): void {
  last = color;
}
