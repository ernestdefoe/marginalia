import Extend from 'flarum/common/extenders';
import Post from 'flarum/common/models/Post';
import UserPageResolver from 'flarum/forum/resolvers/UserPageResolver';

import Bookmark from './models/Bookmark';
import Highlight from './models/Highlight';

/*
 * 🚨 Both halves are needed, and neither fails loudly without the other.
 * Without the store registration the payload's marks are dropped on arrival;
 * without the relationship `post.marginaliaHighlights` is simply not a
 * function, and the only symptom is that nothing is ever drawn.
 */
export default [
  new Extend.Store().add('marginalia-highlights', Highlight).add('marginalia-bookmarks', Bookmark),
  new Extend.Model(Post).hasMany<Highlight>('marginaliaHighlights').hasMany<Bookmark>('marginaliaBookmarks'),
  // 🚨 The page's file, not its folder: a lazy import of a folder is never
  // registered as a chunk by flarum-webpack-config 3.1.0.
  new Extend.Routes().add('user.marginalia', '/u/:username/highlights', () => import('./components/HighlightsPage'), UserPageResolver),
];
