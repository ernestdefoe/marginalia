import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import RequestError from 'flarum/common/utils/RequestError';
import type Mithril from 'mithril';

import { remember, forget, highlightsFor, repaint } from '../state';
import { isMine } from '../utils/mine';
import { COLORS, lastColor, rememberColor, type Color } from '../utils/colors';
import type Highlight from '../models/Highlight';
import type { Description } from '../utils/anchor';
import type { Subject } from '../subject';

interface At {
  top: number;
  left: number;
  /** The top of the selection, in page coordinates: where to go when below does not fit. */
  above?: number;
}

interface LayerState {
  mode: 'toolbar' | 'popup' | null;
  subject: Subject | null;
  at: At | null;
  selection: Description | null;
  ids: string[];
  busy: boolean;
  note: string;
  highlight: Highlight | null;
  docked: boolean;
}

/**
 * The two floating things: the bar that appears over a selection, and the card
 * that appears when a mark is clicked.
 *
 * Both live in one component mounted once on `document.body`, rather than
 * inside the post they belong to. A post's body is server-rendered HTML that
 * gets re-written on every redraw, and anything rendered into it would take
 * the reader's selection down with it the moment they made one.
 */
let state: LayerState = { mode: null, subject: null, at: null, selection: null, ids: [], busy: false, note: '', highlight: null, docked: false };

/**
 * On a touch screen the bar is docked at the top of the screen instead of
 * next to the words: iOS puts its own Copy / Look Up menu just above or
 * below a long-pressed selection, and Android its floating toolbar, so a bar
 * beside the selection ended up underneath one or the other.
 */
export function showToolbar(subject: Subject, selection: Description, at: At, docked = false): void {
  state = { ...state, mode: 'toolbar', subject, selection, at, busy: false, docked };
  m.redraw();
}

export function showPopup(subject: Subject, ids: string[], at: At | null): void {
  const mine = highlightsFor(subject).find((h) => ids.includes(String(h.id())) && isMine(h));

  state = { ...state, mode: 'popup', subject, ids, at, highlight: mine || null, note: mine?.note() || '', busy: false };
  m.redraw();
}

export function dismiss(): void {
  if (!state.mode) return;

  state = { ...state, mode: null, selection: null, ids: [], highlight: null };
  m.redraw();
}

export function isOpen(): boolean {
  return state.mode !== null;
}

/** Public marks: posts only, and only while the forum allows them. */
function canMarkPublicly(subject: Subject | null): boolean {
  return !!subject?.post && app.forum.attribute<boolean>('marginaliaPublicMarks') !== false;
}

function t(key: string, params: Record<string, unknown> = {}) {
  return app.translator.trans('ernestdefoe-marginalia.forum.' + key, params);
}

export default class Layer extends Component {
  view() {
    if (!state.mode) return <div className="Marginalia-layer" />;

    const docked = state.mode === 'toolbar' && state.docked;
    const style = docked ? {} : { top: `${state.at?.top ?? 0}px`, left: `${state.at?.left ?? 0}px` };

    return (
      <div className="Marginalia-layer Marginalia-chrome">
        <div
          className={`Marginalia-float Marginalia-float--${state.mode}` + (docked ? ' Marginalia-float--docked' : '')}
          style={style}
          role={state.mode === 'toolbar' ? 'toolbar' : 'dialog'}
          aria-label={t(state.mode === 'toolbar' ? 'toolbar.label' : 'popup.label')}
          data-marginalia-ids={(state.ids || []).join(',')}
        >
          {state.mode === 'toolbar' ? this.toolbar() : this.popup()}
        </div>
      </div>
    );
  }

  /**
   * 🚨 Kept on screen. The float is placed at the selection's left edge, and
   * at 390px a selection near the right margin put most of the bar past the
   * edge of the phone. Measured after it is drawn, then pulled back in.
   */
  onupdate(vnode: Mithril.VnodeDOM) {
    const float = (vnode.dom as HTMLElement).querySelector<HTMLElement>('.Marginalia-float');

    if (!float || float.classList.contains('Marginalia-float--docked')) return;

    const width = float.offsetWidth;
    const max = window.scrollX + document.documentElement.clientWidth - width - 8;
    const left = parseFloat(float.style.left || '0');

    if (left > max) float.style.left = `${Math.max(window.scrollX + 8, max)}px`;

    // Below the words unless that runs past the bottom of the screen (a
    // phone's keyboard, a cookie bar, the last line of a post): then above.
    const above = state.at?.above;
    const bottom = float.getBoundingClientRect().bottom;
    const room = (window.visualViewport?.height ?? window.innerHeight) - 8;

    if (above !== undefined && bottom > room && above - float.offsetHeight - 8 > window.scrollY) {
      float.style.top = `${above - float.offsetHeight - 8}px`;
    }
  }

  toolbar() {
    if (state.busy) return <LoadingIndicator display="inline" size="small" />;

    // 🚨 Not `Button--icon` for the labelled actions: that class is core's
    // icon-ONLY button and it hides the label.
    return [
      <div className="Marginalia-swatches">
        {COLORS.map((color) => (
          <button
            type="button"
            className={`Marginalia-swatch Marginalia-swatch--${color}`}
            aria-label={t('toolbar.color', { color: t('colors.' + color) })}
            title={t('colors.' + color)}
            onclick={() => this.create(false, color)}
          />
        ))}
      </div>,
      <Button className="Button Marginalia-action" icon="fas fa-note-sticky" onclick={() => this.create(false, lastColor(), true)}>
        {t('toolbar.note')}
      </Button>,
      canMarkPublicly(state.subject) ? (
        <Button className="Button Marginalia-action" icon="fas fa-users" onclick={() => this.create(true, null)}>
          {t('toolbar.public')}
        </Button>
      ) : null,
    ];
  }

  popup() {
    const all = highlightsFor(state.subject).filter((h) => state.ids.includes(String(h.id())));
    const publicCount = all.filter((h) => h.isPublic()).length;

    return (
      <div className="Marginalia-card">
        <div className="Marginalia-card-heat">{publicCount ? t('popup.marked_by', { count: publicCount }) : t('popup.private_only')}</div>
        {state.highlight ? this.ownCard(state.highlight) : null}
      </div>
    );
  }

  /** The reader's own mark: colour, note, visibility, remove. */
  ownCard(mine: Highlight) {
    return (
      <div className="Marginalia-card-note">
        <div className="Marginalia-swatches Marginalia-swatches--card" role="radiogroup" aria-label={t('popup.color')}>
          {COLORS.map((color) => (
            <button
              type="button"
              role="radio"
              aria-checked={mine.color() === color ? 'true' : 'false'}
              className={`Marginalia-swatch Marginalia-swatch--${color}` + (mine.color() === color ? ' is-active' : '')}
              aria-label={t('colors.' + color)}
              title={t('colors.' + color)}
              onclick={() => this.setColor(color)}
            />
          ))}
        </div>
        <textarea
          className="FormControl"
          rows={3}
          dir="auto"
          placeholder={t('popup.note_placeholder')}
          value={state.note}
          oninput={(e: InputEvent) => {
            state.note = (e.target as HTMLTextAreaElement).value;
          }}
        />
        {this.cardActions(mine)}
      </div>
    );
  }

  cardActions(mine: Highlight) {
    const user = app.session.user;

    return [
      <div className="Marginalia-card-actions">
        <Button className="Button Button--primary Button--small" loading={state.busy} onclick={() => this.saveNote()}>
          {t('popup.save')}
        </Button>
        {canMarkPublicly(state.subject) || mine.isPublic() ? (
          <Button className="Button Button--link Button--small" onclick={() => this.toggleVisibility()}>
            {mine.isPublic() ? t('popup.make_private') : t('popup.make_public')}
          </Button>
        ) : null}
        <Button className="Button Button--link Button--small Marginalia-remove" onclick={() => this.remove()}>
          {t('popup.remove')}
        </Button>
      </div>,
      user ? (
        <Link className="Marginalia-card-all" href={app.route('user.marginalia', { username: user.slug() })} onclick={() => dismiss()}>
          {t('popup.all')}
        </Link>
      ) : null,
    ];
  }

  async create(isPublic: boolean, color: Color | null, openNote = false): Promise<void> {
    const { subject, selection } = state;

    if (!subject || !selection) return;

    if (color) rememberColor(color);

    state.busy = true;
    m.redraw();

    try {
      /*
       * 🚨 Keep what save() RESOLVES WITH, not the record it was called on.
       *
       * Flarum pushes the response through the store, and the store hands back
       * its own instance — the local record stays id-less. Holding on to it
       * poisoned three things at once, none of which pointed at the cause:
       * the new mark drew with no id, a second mark was deduplicated away
       * against the first (both stringified to "undefined"), and the popup
       * opened on the wrong highlight entirely.
       */
      const highlight = app.store.createRecord<Highlight>('marginalia-highlights');

      const created =
        (await highlight.save({
          ...selection,
          isPublic,
          color,
          note: '',
          source: subject.source,
          sourceId: Number(subject.id),
          ...(subject.post ? { relationships: { post: subject.post } } : {}),
        })) || highlight;

      remember(subject, created);

      if (openNote) {
        showPopup(subject, [String(created.id())], state.at);
      } else {
        dismiss();
      }

      window.getSelection()?.removeAllRanges();
    } catch (error) {
      failed(error);
    }

    m.redraw();
  }

  async setColor(color: Color): Promise<void> {
    if (!state.highlight) return;

    rememberColor(color);

    try {
      await state.highlight.save({ color });

      if (state.subject) repaint(state.subject);
    } catch (error) {
      failed(error);
    }

    m.redraw();
  }

  async saveNote(): Promise<void> {
    if (!state.highlight) return;

    state.busy = true;
    m.redraw();

    try {
      await state.highlight.save({ note: state.note });
      dismiss();
    } catch (error) {
      failed(error);
    }

    m.redraw();
  }

  async toggleVisibility(): Promise<void> {
    if (!state.highlight) return;

    const next = !state.highlight.isPublic();

    state.busy = true;
    m.redraw();

    try {
      await state.highlight.save({ isPublic: next });
      state.busy = false;

      // The heat counts public marks only, so the post's colour changes too.
      if (state.subject) repaint(state.subject);
    } catch (error) {
      failed(error);
    }

    m.redraw();
  }

  async remove(): Promise<void> {
    if (!state.highlight) return;

    state.busy = true;
    m.redraw();

    try {
      await state.highlight.delete();

      if (state.subject) forget(state.subject, state.highlight);
      dismiss();
    } catch (error) {
      failed(error);
    }

    m.redraw();
  }
}

/**
 * Every failed save ends here, so none of them leaves the reader guessing.
 *
 * A failed request has already been announced: core's request error handler
 * shows the server's own message (a note over the length limit, a mark that
 * was removed elsewhere), and a second, vaguer alert on top of it would only
 * add noise. Anything else (the request never went out, or handling its
 * response threw) gets this extension's alert instead.
 */
function failed(error: unknown): void {
  state.busy = false;

  if (!(error instanceof RequestError)) {
    app.alerts.show({ type: 'error' }, t('error'));
  }
}
