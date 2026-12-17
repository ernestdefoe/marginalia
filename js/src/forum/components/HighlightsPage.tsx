import app from 'flarum/forum/app';
import UserPage, { type IUserPageAttrs } from 'flarum/forum/components/UserPage';
import Button from 'flarum/common/components/Button';
import Link from 'flarum/common/components/Link';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Dropdown from 'flarum/common/components/Dropdown';
import Placeholder from 'flarum/common/components/Placeholder';
import Select from 'flarum/common/components/Select';
import humanTime from 'flarum/common/helpers/humanTime';
import extractText from 'flarum/common/utils/extractText';
import RequestError from 'flarum/common/utils/RequestError';
import type Mithril from 'mithril';

import type Bookmark from '../models/Bookmark';
import type Highlight from '../models/Highlight';
import type { SourceLabel } from '../models/Highlight';
import { COLORS } from '../utils/colors';
import { flashOnArrival } from '../utils/paint';

type Tab = 'highlights' | 'bookmarks';

interface Filters {
  q: string;
  color: string;
  source: string;
  notes: boolean;
}

/**
 * 🚨 A copy of the params, every time: `app.route()` deletes each parameter
 * it puts into the path from the object it is handed, so passing the stored
 * label emptied it, and the next link built from it went to a 404.
 */
function urlOf(label: SourceLabel): string {
  return app.route(label.route.name, { ...label.route.params });
}

function t(key: string, params: Record<string, unknown> = {}) {
  return app.translator.trans('ernestdefoe-marginalia.forum.page.' + key, params);
}

/**
 * /u/:username/highlights — everything the reader has marked, noted and
 * bookmarked, searchable and grouped by where it is.
 *
 * 🚨 Only ever the reader's own. The API lists the ACTOR's rows whatever
 * profile this is opened on, so visiting somebody else's address can never
 * show their highlights; the page says so instead of showing yours there.
 */
export default class HighlightsPage extends UserPage<IUserPageAttrs> {
  tab: Tab = 'highlights';
  filters: Filters = { q: '', color: '', source: '', notes: false };
  highlights: Highlight[] = [];
  bookmarks: Bookmark[] = [];
  loading = false;
  more = false;
  editing: string | null = null;
  busy = new Set<string>();
  draft = '';
  private searchTimer: ReturnType<typeof setTimeout> | undefined;

  oninit(vnode: Mithril.Vnode<IUserPageAttrs, this>) {
    super.oninit(vnode);

    app.setTitle(extractText(t('title')));

    this.loadUser(m.route.param('username')).then(() => {
      if (this.isOwn()) this.refresh();
    });
  }

  isOwn(): boolean {
    return !!this.user && !!app.session.user && this.user.id() === app.session.user.id();
  }

  content() {
    if (!this.isOwn()) {
      return (
        <div className="MarginaliaPage">
          <Placeholder text={t('private')} />
        </div>
      );
    }

    return (
      <div className="MarginaliaPage">
        {this.head()}

        {this.tab === 'highlights' ? this.highlightFilters() : null}

        <div className="MarginaliaPage-list" aria-busy={this.loading ? 'true' : 'false'}>
          {this.tab === 'highlights' ? this.highlightList() : this.bookmarkList()}
        </div>

        {this.loading ? <LoadingIndicator /> : null}

        {!this.loading && this.more ? (
          <div className="MarginaliaPage-more">
            <Button className="Button" onclick={() => this.load(true)}>
              {t('more')}
            </Button>
          </div>
        ) : null}
      </div>
    );
  }

  highlightFilters() {
    const sources = app.forum.attribute<string[]>('marginaliaSources') || ['post'];

    return (
      <div className="MarginaliaPage-filters">
        <input
          className="FormControl MarginaliaPage-search"
          type="search"
          dir="auto"
          placeholder={extractText(t('search'))}
          aria-label={extractText(t('search'))}
          value={this.filters.q}
          oninput={(e: InputEvent) => {
            this.filters.q = (e.target as HTMLInputElement).value;
            clearTimeout(this.searchTimer);
            this.searchTimer = setTimeout(() => this.refresh(), 300);
          }}
        />

        {this.colorFilter()}

        {sources.length > 1 ? (
          <Select
            className="MarginaliaPage-source"
            wrapperAttrs={{ className: 'MarginaliaPage-sourceWrap' }}
            aria-label={extractText(t('source'))}
            value={this.filters.source}
            options={this.sourceOptions(sources)}
            onchange={(value: string) => this.setFilter('source', value)}
          />
        ) : null}

        <label className="checkbox MarginaliaPage-notes">
          <input
            type="checkbox"
            checked={this.filters.notes}
            onchange={(e: Event) => this.setFilter('notes', (e.target as HTMLInputElement).checked)}
          />
          {t('notes_only')}
        </label>
      </div>
    );
  }

  highlightList(): Mithril.Children {
    if (!this.highlights.length) {
      if (this.loading) return null;

      const filtered = this.filters.q || this.filters.color || this.filters.source || this.filters.notes;

      return <Placeholder text={filtered ? t('empty_filtered') : t('empty')} />;
    }

    const groups = new Map<string, Highlight[]>();

    this.highlights.forEach((h) => {
      const key = `${h.source()}:${h.sourceId()}`;

      if (!groups.has(key)) groups.set(key, []);

      groups.get(key)!.push(h);
    });

    return [...groups.values()].map((items) => {
      const label = items[0].sourceLabel();

      return (
        <section className="MarginaliaPage-group">
          <h3 className="MarginaliaPage-groupTitle">
            {this.titleLink(label, items[0].source())}
            {label?.context ? <span className="MarginaliaPage-context">{label.context}</span> : null}
          </h3>
          {items.map((h) => this.highlightItem(h))}
        </section>
      );
    });
  }

  highlightItem(h: Highlight): Mithril.Children {
    const id = String(h.id());
    const label = h.sourceLabel();
    const editing = this.editing === id;

    return (
      <article className="MarginaliaPage-item" data-marginalia-color={h.color() || undefined} key={id}>
        <blockquote className="MarginaliaPage-quote" dir="auto">
          {h.quoted()}
        </blockquote>

        {this.noteBlock(h, editing)}

        <footer className="MarginaliaPage-meta">
          {h.createdAt() ? <span className="MarginaliaPage-when">{humanTime(h.createdAt()!)}</span> : null}
          {h.isPublic() ? <span className="MarginaliaPage-public">{t('public')}</span> : null}
          {label?.number ? <span className="MarginaliaPage-number">#{label.number}</span> : null}
          {this.itemActions(h, editing)}
        </footer>
      </article>
    );
  }

  head(): Mithril.Children {
    return (
      <div className="MarginaliaPage-head">
        <div className="MarginaliaPage-tabs" role="tablist">
          {(['highlights', 'bookmarks'] as Tab[]).map((tab) => (
            <Button
              className={'Button Button--link MarginaliaPage-tab' + (this.tab === tab ? ' is-active' : '')}
              role="tab"
              aria-selected={this.tab === tab ? 'true' : 'false'}
              onclick={() => this.switchTab(tab)}
            >
              {t('tabs.' + tab)}
            </Button>
          ))}
        </div>
        <Dropdown
          className="MarginaliaPage-export"
          buttonClassName="Button"
          icon="fas fa-download"
          label={t('export.button')}
          accessibleToggleLabel={extractText(t('export.button'))}
        >
          <a className="Button Button--link hasIcon" href={app.forum.attribute('apiUrl') + '/marginalia/export?format=markdown'} download>
            <i className="icon fab fa-markdown Button-icon" aria-hidden="true" />
            <span className="Button-label">{t('export.markdown')}</span>
          </a>
          <a className="Button Button--link hasIcon" href={app.forum.attribute('apiUrl') + '/marginalia/export?format=json'} download>
            <i className="icon fas fa-code Button-icon" aria-hidden="true" />
            <span className="Button-label">{t('export.json')}</span>
          </a>
        </Dropdown>
      </div>
    );
  }

  colorFilter(): Mithril.Children {
    return (
      <div className="MarginaliaPage-colors" role="radiogroup" aria-label={extractText(t('color'))}>
        <button
          type="button"
          role="radio"
          aria-checked={!this.filters.color ? 'true' : 'false'}
          className={'MarginaliaPage-colorAll' + (!this.filters.color ? ' is-active' : '')}
          onclick={() => this.setFilter('color', '')}
        >
          {t('all')}
        </button>
        {COLORS.map((color) => (
          <button
            type="button"
            role="radio"
            aria-checked={this.filters.color === color ? 'true' : 'false'}
            aria-label={extractText(app.translator.trans('ernestdefoe-marginalia.forum.colors.' + color))}
            title={extractText(app.translator.trans('ernestdefoe-marginalia.forum.colors.' + color))}
            className={`Marginalia-swatch Marginalia-swatch--${color}` + (this.filters.color === color ? ' is-active' : '')}
            onclick={() => this.setFilter('color', this.filters.color === color ? '' : color)}
          />
        ))}
      </div>
    );
  }

  noteBlock(h: Highlight, editing: boolean): Mithril.Children {
    const id = String(h.id());

    return editing ? (
      <div className="MarginaliaPage-edit">
        <textarea
          className="FormControl"
          rows={3}
          dir="auto"
          aria-label={extractText(t('note'))}
          value={this.draft}
          oninput={(e: InputEvent) => (this.draft = (e.target as HTMLTextAreaElement).value)}
        />
        <div className="MarginaliaPage-editActions">
          <Button className="Button Button--primary Button--small" loading={this.busy.has('note' + id)} onclick={() => this.saveNote(h)}>
            {app.translator.trans('ernestdefoe-marginalia.forum.popup.save')}
          </Button>
          <Button className="Button Button--link Button--small" onclick={() => (this.editing = null)}>
            {t('cancel')}
          </Button>
        </div>
      </div>
    ) : h.note() ? (
      <p className="MarginaliaPage-note" dir="auto">
        <i className="icon fas fa-note-sticky" aria-hidden="true" />
        {h.note()}
      </p>
    ) : null;
  }

  itemActions(h: Highlight, editing: boolean): Mithril.Children {
    const id = String(h.id());
    const label = h.sourceLabel();

    return (
      <span className="MarginaliaPage-actions">
        {label ? (
          <Button className="Button Button--link Button--small" icon="fas fa-arrow-right" onclick={() => this.jump(h, label)}>
            {t('jump')}
          </Button>
        ) : null}
        {!editing ? (
          <Button
            className="Button Button--link Button--small"
            icon="fas fa-pen"
            onclick={() => {
              this.editing = id;
              this.draft = h.note() || '';
            }}
          >
            {h.note() ? t('edit_note') : t('add_note')}
          </Button>
        ) : null}
        <Button
          className="Button Button--link Button--small Marginalia-remove"
          icon="fas fa-trash-can"
          disabled={this.busy.has('h' + id)}
          onclick={() => this.removeHighlight(h)}
        >
          {app.translator.trans('ernestdefoe-marginalia.forum.popup.remove')}
        </Button>
      </span>
    );
  }

  bookmarkList(): Mithril.Children {
    if (!this.bookmarks.length) return this.loading ? null : <Placeholder text={t('bookmarks_empty')} />;

    return (
      <ul className="MarginaliaPage-bookmarks">
        {this.bookmarks.map((b) => {
          const label = b.sourceLabel();

          return (
            <li className="MarginaliaPage-bookmark" key={String(b.id())}>
              <i className={'fas ' + (b.source() === 'post' ? 'fa-comment' : 'fa-book-open') + ' MarginaliaPage-bookmarkIcon'} aria-hidden="true" />
              <div className="MarginaliaPage-bookmarkText">
                {this.titleLink(label, b.source())}
                <span className="MarginaliaPage-context">
                  {label?.context ? label.context + ' · ' : ''}
                  {label?.number ? '#' + label.number + ' · ' : ''}
                  {b.createdAt() ? humanTime(b.createdAt()!) : null}
                </span>
              </div>
              <Button
                className="Button Button--icon Button--link Marginalia-remove"
                icon="fas fa-xmark"
                disabled={this.busy.has('b' + b.id())}
                aria-label={extractText(app.translator.trans('ernestdefoe-marginalia.forum.bookmark.remove'))}
                onclick={() => this.removeBookmark(b)}
              />
            </li>
          );
        })}
      </ul>
    );
  }

  titleLink(label: SourceLabel | undefined, source: string): Mithril.Children {
    if (!label) return <span className="MarginaliaPage-gone">{t('gone', { source: this.sourceName(source) })}</span>;

    return (
      <Link className="MarginaliaPage-title" href={urlOf(label)} dir="auto">
        {label.title}
      </Link>
    );
  }

  /** Keyed by source name, never by a number (JS would sort numeric keys first). */
  sourceOptions(sources: string[]): Record<string, string> {
    const options: Record<string, string> = { '': extractText(t('sources.all')) };

    sources.forEach((name) => (options[name] = this.sourceName(name)));

    return options;
  }

  sourceName(name: string): string {
    const key = 'ernestdefoe-marginalia.forum.page.sources.' + name;
    const text = extractText(app.translator.trans(key));

    return text && text !== key ? text : name;
  }

  switchTab(tab: Tab): void {
    if (this.tab === tab) return;

    this.tab = tab;
    this.refresh();
  }

  setFilter<K extends keyof Filters>(name: K, value: Filters[K]): void {
    this.filters[name] = value;
    this.refresh();
  }

  refresh(): void {
    this.highlights = [];
    this.bookmarks = [];
    this.load(false);
  }

  load(append: boolean): void {
    const tab = this.tab;
    const offset = tab === 'highlights' ? this.highlights.length : this.bookmarks.length;
    const filter: Record<string, string> = {};

    if (tab === 'highlights') {
      if (this.filters.q.trim()) filter.q = this.filters.q.trim();
      if (this.filters.color) filter.color = this.filters.color;
      if (this.filters.source) filter.source = this.filters.source;
      if (this.filters.notes) filter.kind = 'notes';
    }

    this.loading = true;
    m.redraw();

    const request = { filter, page: { offset: append ? offset : 0, limit: 30, total: 0 } };
    const type = tab === 'highlights' ? 'marginalia-highlights' : 'marginalia-bookmarks';
    const snapshot = JSON.stringify([tab, this.filters]);

    app.store
      .find<(Highlight | Bookmark)[]>(type, request)
      .then((results) => {
        // A slower, older request must not overwrite a newer search.
        if (snapshot !== JSON.stringify([this.tab, this.filters])) return;

        if (tab === 'highlights') this.highlights = [...(append ? this.highlights : []), ...(results as Highlight[])];
        else this.bookmarks = [...(append ? this.bookmarks : []), ...(results as Bookmark[])];

        this.more = !!results.payload?.links?.next;
      })
      .finally(() => {
        this.loading = false;
        m.redraw();
      });
  }

  jump(h: Highlight, label: SourceLabel): void {
    flashOnArrival(String(h.id()));
    m.route.set(urlOf(label));
  }

  async saveNote(h: Highlight): Promise<void> {
    await this.guard('note' + h.id(), async () => {
      await h.save({ note: this.draft });
      this.editing = null;
    });
  }

  async removeHighlight(h: Highlight): Promise<void> {
    if (!confirm(extractText(t('confirm_remove')))) return;

    await this.guard('h' + h.id(), async () => {
      await h.delete();
      this.highlights = this.highlights.filter((x) => x !== h);
    });
  }

  async removeBookmark(b: Bookmark): Promise<void> {
    await this.guard('b' + b.id(), async () => {
      await b.delete();
      this.bookmarks = this.bookmarks.filter((x) => x !== b);
    });
  }

  /**
   * One request per row at a time: a second tap on Remove while the first is
   * still on its way would delete a row that is already gone. A failure has
   * been shown by core's request handler already; anything else gets ours.
   */
  async guard(key: string, work: () => Promise<void>): Promise<void> {
    if (this.busy.has(key)) return;

    this.busy.add(key);
    m.redraw();

    try {
      await work();
    } catch (error) {
      if (!(error instanceof RequestError)) app.alerts.show({ type: 'error' }, app.translator.trans('ernestdefoe-marginalia.forum.error'));
    } finally {
      this.busy.delete(key);
      m.redraw();
    }
  }
}
