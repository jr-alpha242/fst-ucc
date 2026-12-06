import assert from "node:assert/strict";
import test from "node:test";

import { AsyncTtlCache } from "../src/modules/iam/services/asyncTtlCache.ts";

test("coalesces concurrent identity requests, caches briefly, and invalidates", async () => {
  const cache = new AsyncTtlCache<number>(5_000);
  let requests = 0;
  const load = async () => {
    requests += 1;
    return requests;
  };

  const concurrent = await Promise.all([
    cache.get(load),
    cache.get(load),
    cache.get(load),
  ]);
  assert.deepEqual(concurrent, [1, 1, 1]);
  assert.equal(await cache.get(load), 1);
  assert.equal(requests, 1);

  cache.invalidate();
  assert.equal(await cache.get(load), 2);
  assert.equal(requests, 2);
});
