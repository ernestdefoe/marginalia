import type Bookmark from '../forum/models/Bookmark';
import type Highlight from '../forum/models/Highlight';

declare module 'flarum/common/models/Post' {
  export default interface Post {
    /** Registered by the Extend.Model extender in forum/extend.ts. */
    marginaliaHighlights(): (Highlight | undefined)[] | false;
    /** The reader's own bookmark of this post, if any; absent for guests. */
    marginaliaBookmarks(): (Bookmark | undefined)[] | false;
  }
}
