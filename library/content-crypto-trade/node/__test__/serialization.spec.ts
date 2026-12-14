import { expect, test } from '@jest/globals';
import { toJsonString } from '../src/lib/util';

test('serializes the public field names in a WebSocket payload', () => {
    const json = toJsonString({ _op: 'subscribe', _args: [{ _channel: 'ticker' }] });
    expect(JSON.parse(json!)).toEqual({ op: 'subscribe', args: [{ channel: 'ticker' }] });
});
