export class AsyncTtlCache<T> {
  private cachedValue: T | undefined;
  private cachedAt = 0;
  private pendingRequest: Promise<T> | null = null;
  private version = 0;
  private readonly ttlMs: number;

  constructor(ttlMs: number) {
    this.ttlMs = ttlMs;
  }

  get(
    load: () => Promise<T>,
    shouldCache: (value: T) => boolean = () => true
  ): Promise<T> {
    if (
      this.cachedValue !== undefined
      && Date.now() - this.cachedAt < this.ttlMs
    ) {
      return Promise.resolve(this.cachedValue);
    }
    if (this.pendingRequest) return this.pendingRequest;

    const requestVersion = this.version;
    const request = load()
      .then((value) => {
        if (requestVersion === this.version && shouldCache(value)) {
          this.cachedValue = value;
          this.cachedAt = Date.now();
        }
        return value;
      })
      .finally(() => {
        if (this.pendingRequest === request) this.pendingRequest = null;
      });
    this.pendingRequest = request;
    return request;
  }

  invalidate(): void {
    this.version += 1;
    this.cachedValue = undefined;
    this.cachedAt = 0;
    this.pendingRequest = null;
  }
}
