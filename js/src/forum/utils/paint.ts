import app from 'flarum/forum/app';

import { locate, plainText, rangeFor } from './anchor';
import { highlightsFor, versionOf } from '../state';
import { isMine } from './mine';
import { bodyOf, type Subject } from '../subject';
import type Highlight from '../models/Highlight';

/**
 * Draw the marks on one rendered post.
 *
 * 🚨 Everything here has to be idempotent and reversible: `onupdate` runs on
 * every redraw, and the post body is server-rendered HTML that Mithril will
 * happily leave alone between renders. So each pass strips what the last pass
 * drew before drawing again — otherwise a mark inside a mark inside a mark,
 * and offsets computed from a body full of our own wrappers.
 */
const MARK = 'Marginalia-mark';

interface Placed {
  highlight: Highlight;
  start: number;
  length: number;
}

interface Segment {
  from: number;
  to: number;
  covering: Placed[];
  publicCount: number;
  mine: boolean;
  color: string | null;
}

export function paint(element: HTMLElement, subject: Subject): void {
  if (!element || !subject) return;

  const body = bodyOf(element);

  if (!body) return;

  // So a click or a selection anywhere inside this subject can name it
  // without depending on core's markup.
  element.dataset.marginaliaSource = subject.source;
  element.dataset.marginaliaId = subject.id;

  // 🚨 Only when something changed. A lesson page redraws on every global
  // redraw, and re-wrapping its text each time replaced the very text nodes
  // a reader was selecting, on a phone mid long-press. Mithril replacing the
  // body (an edit, another lesson) changes its first child, so that repaints.
  const version = versionOf(subject);
  const last = painted.get(body);
  const highlights = highlightsFor(subject);

  if (last && last.version === version && last.first === body.firstChild && !isPending(highlights)) return;

  unpaint(body);

  if (highlights.length) {
    const text = plainText(body);
    const placed = place(text, highlights);

    // 🚨 Applied back to front. Wrapping text in a span splits the text node
    // it was in, which invalidates every offset after it — going backwards
    // means each wrap only disturbs text the loop has already dealt with.
    segmentsFor(text, placed)
      .reverse()
      .forEach((segment) => wrap(body, segment));
  }

  painted.set(body, { version, first: body.firstChild });
  flashPending(body, highlights);
}

const painted = new WeakMap<HTMLElement, { version: string; first: Node | null }>();

function isPending(highlights: Highlight[]): boolean {
  return !!pending && highlights.some((h) => String(h.id()) === pending);
}

/**
 * "Jump to" from the highlights page: once the passage is drawn, bring it
 * into view and make it pulse, once. A passage that has been edited away
 * cannot be shown, so the reader is told rather than left looking.
 */
let pending: string | null = null;

export function flashOnArrival(id: string): void {
  pending = id;
}

function flashPending(body: HTMLElement, highlights: Highlight[]): void {
  const id = pending;

  if (!id || !isPending(highlights)) return;

  pending = null;

  // Let core finish scrolling to the post first; then the passage.
  setTimeout(() => {
    const mark = Array.from(body.querySelectorAll<HTMLElement>('.' + MARK)).find((span) =>
      (span.dataset.marginaliaIds || '').split(',').includes(id)
    );

    if (!mark) {
      app.alerts.show({ type: 'warning' }, app.translator.trans('ernestdefoe-marginalia.forum.jump.gone'));

      return;
    }

    mark.scrollIntoView({ block: 'center', behavior: 'smooth' });
    mark.classList.remove('Marginalia-flash');
    void mark.offsetWidth; // restart the animation
    mark.classList.add('Marginalia-flash');
  }, 450);
}

/**
 * Resolve every mark to where it is NOW, dropping any whose passage has been
 * edited away. A mark that cannot be found is not guessed at.
 */
function place(text: string, highlights: Highlight[]): Placed[] {
  const placed: Placed[] = [];

  highlights.forEach((highlight) => {
    const at = locate(text, {
      start: highlight.start(),
      quoted: highlight.quoted(),
      prefix: highlight.prefix(),
      suffix: highlight.suffix(),
    });

    if (at) placed.push({ highlight, ...at });
  });

  return placed;
}

/**
 * Heat: how many people marked each character.
 *
 * Drawn as a sweep over boundaries rather than by nesting the marks, because
 * marks overlap freely — two readers rarely select exactly the same words,
 * and three nested spans would give the middle of a sentence three
 * backgrounds and three click targets.
 */
function segmentsFor(text: string, placed: Placed[]): Segment[] {
  const boundaries = new Set([0, text.length]);

  placed.forEach(({ start, length }) => {
    boundaries.add(start);
    boundaries.add(start + length);
  });

  const points = [...boundaries].sort((a, b) => a - b);
  const segments: Segment[] = [];

  for (let i = 0; i < points.length - 1; i++) {
    const from = points[i];
    const to = points[i + 1];
    const covering = placed.filter((p) => p.start < to && p.start + p.length > from);

    if (to <= from || !covering.length) continue;

    segments.push({
      from,
      to,
      covering,
      publicCount: covering.filter((c) => c.highlight.isPublic()).length,
      mine: covering.some((c) => isMine(c.highlight)),
      color: colorOf(covering),
    });
  }

  return segments;
}

/**
 * The reader's own colour for a stretch: of their marks covering it, the one
 * made last wins, the way a second pass with a highlighter pen covers the
 * first. Other people's colours are never sent, so never drawn.
 */
function colorOf(covering: Placed[]): string | null {
  const own = covering.filter((c) => isMine(c.highlight) && c.highlight.color()).sort((a, b) => Number(a.highlight.id()) - Number(b.highlight.id()));

  return own.length ? own[own.length - 1].highlight.color() || null : null;
}

function wrap(body: HTMLElement, segment: Segment): void {
  const range = rangeFor(body, segment.from, segment.to - segment.from);

  if (!range) return;

  const span = document.createElement('span');

  span.className = MARK;
  span.dataset.marginaliaPublic = String(segment.publicCount);
  span.dataset.marginaliaIds = segment.covering.map((c) => c.highlight.id()).join(',');

  if (segment.mine) span.dataset.marginaliaMine = 'true';
  if (segment.color) span.dataset.marginaliaColor = segment.color;

  // Four steps is as much as a background tint can say before it stops
  // meaning anything. Past three marks it is simply "a lot of people".
  span.dataset.marginaliaHeat = String(Math.min(segment.publicCount, 4));

  try {
    range.surroundContents(span);
  } catch {
    // A selection crossing an element boundary (half a sentence and half a
    // link) cannot be wrapped in one span. Skipping that segment loses a
    // little colour; splitting it by hand loses the reader's place.
  }
}

export function unpaint(body: HTMLElement): void {
  body.querySelectorAll('.' + MARK).forEach((span) => {
    const parent = span.parentNode!;

    while (span.firstChild) parent.insertBefore(span.firstChild, span);

    parent.removeChild(span);
    parent.normalize(); // or the text nodes stay split and offsets drift
  });
}
