import app from 'flarum/forum/app';
import type Post from 'flarum/common/models/Post';

/**
 * Something with text a reader can mark: a post, a Syllabus lesson, or what
 * another extension registers (see README, "Adding a source").
 *
 * Posts carry their marks with them in the API payload. Every other source is
 * an element stamped with `data-marginalia-source` and `data-marginalia-id`,
 * whose marks are fetched once, the first time it is drawn.
 */
export interface Subject {
  source: string;
  id: string;
  post: Post | null;
}

export function keyOf(subject: Subject): string {
  return `${subject.source}:${subject.id}`;
}

export function postSubject(post: Post): Subject {
  return { source: 'post', id: String(post.id()), post };
}

/**
 * Which subject a DOM node belongs to.
 *
 * 🚨 Read from the attributes paint() stamps, with core's own stream wrapper
 * as the fallback. The obvious `article.id` is empty in Flarum 2 — nothing
 * writes `post-123` any more — and a selection handler that cannot name its
 * post silently does nothing at all, which is exactly how this first behaved.
 */
export function subjectFor(node: Element): Subject | null {
  const stamped = node.closest<HTMLElement>('[data-marginalia-source]');

  if (stamped?.dataset.marginaliaSource && stamped.dataset.marginaliaId) {
    const { marginaliaSource: source, marginaliaId: id } = stamped.dataset;

    if (source === 'post') {
      const post = app.store.getById<Post>('posts', id);

      return post ? postSubject(post) : null;
    }

    return { source, id, post: null };
  }

  const id = node.closest<HTMLElement>('.PostStream-item')?.dataset.id;
  const post = id ? app.store.getById<Post>('posts', id) : null;

  return post ? postSubject(post) : null;
}

/** The element holding a subject's words. */
export function bodyOf(element: HTMLElement): HTMLElement | null {
  return element.matches('.Post-body, [data-marginalia-body]') ? element : element.querySelector<HTMLElement>('.Post-body, [data-marginalia-body]');
}
