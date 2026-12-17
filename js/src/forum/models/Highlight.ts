import Model from 'flarum/common/Model';
import type Post from 'flarum/common/models/Post';
import type User from 'flarum/common/models/User';

/** Where a highlight or bookmark lives, worked out by the server for the reader's own lists. */
export interface SourceLabel {
  title: string;
  context: string | null;
  number?: number;
  route: { name: string; params: Record<string, string | number> };
}

/**
 * One marked passage, client side.
 *
 * 🚨 `note` and `color` are not always present: the API serialises them for
 * their author only, so on somebody else's public mark the attributes are
 * simply absent rather than empty. Anything reading them has to treat
 * undefined as "not mine to see".
 */
export default class Highlight extends Model {
  isPublic() {
    return Model.attribute<boolean>('isPublic').call(this);
  }

  note() {
    return Model.attribute<string | null | undefined>('note').call(this);
  }

  color() {
    return Model.attribute<string | null | undefined>('color').call(this);
  }

  source() {
    return Model.attribute<string>('source').call(this) || 'post';
  }

  sourceId() {
    return Model.attribute<number | null>('sourceId').call(this);
  }

  sourceLabel() {
    return Model.attribute<SourceLabel | undefined>('sourceLabel').call(this);
  }

  start() {
    return Model.attribute<number>('start').call(this);
  }

  length() {
    return Model.attribute<number>('length').call(this);
  }

  quoted() {
    return Model.attribute<string>('quoted').call(this);
  }

  prefix() {
    return Model.attribute<string | null>('prefix').call(this);
  }

  suffix() {
    return Model.attribute<string | null>('suffix').call(this);
  }

  createdAt() {
    return Model.attribute('createdAt', Model.transformDate).call(this);
  }

  user() {
    return Model.hasOne<User>('user').call(this);
  }

  post() {
    return Model.hasOne<Post>('post').call(this);
  }
}
