import Model from 'flarum/common/Model';

import type { SourceLabel } from './Highlight';

/** A post or lesson the reader kept. Only ever the reader's own. */
export default class Bookmark extends Model {
  source() {
    return Model.attribute<string>('source').call(this) || 'post';
  }

  sourceId() {
    return Model.attribute<number>('sourceId').call(this);
  }

  sourceLabel() {
    return Model.attribute<SourceLabel | undefined>('sourceLabel').call(this);
  }

  createdAt() {
    return Model.attribute('createdAt', Model.transformDate).call(this);
  }
}
