/**
 * Handles client-side logic for the "Unused" media type in the verification modal.
 * Manages shuffling, batching, and providing segments of unused media items.
 */
export default class UnusedMediaHandler {
  /**
   * @type {Array<Object>}
   */
  #shuffledUnusedItems = [];

  /**
   * @type {number}
   */
  #currentOffset = 0;

  /**
   * @type {number}
   */
  #batchSize = 20;

  /**
   * Initializes the handler with the full list of unused media items and batch size.
   * The expectation is that the server provides all "unused" items at once,
   * and this handler manages client-side pagination/batching.
   *
   * @param {Array<Object>} initialSamples The array of all unused media samples.
   * @param {number} batchSize The number of items per batch.
   */
  constructor(initialSamples, batchSize) {
    this.#shuffledUnusedItems = [...initialSamples]; // Create a copy
    this.#shuffleArray(this.#shuffledUnusedItems);
    this.#currentOffset = 0;
    this.#batchSize = batchSize || 20;
    console.log(
      `UnusedMediaHandler initialized with ${
        this.#shuffledUnusedItems.length
      } items, batch size ${this.#batchSize}.`
    );
  }

  /**
   * Shuffles array in place (Fisher-Yates algorithm).
   *
   * @param {Array<Object>} array The array to shuffle.
   */
  #shuffleArray(array) {
    for (let i = array.length - 1; i > 0; i--) {
      const j = Math.floor(Math.random() * (i + 1));
      [array[i], array[j]] = [array[j], array[i]];
    }
  }

  /**
   * Gets the next batch of unused media items.
   *
   * @returns {Array<Object>} The next batch of items, or an empty array if no more items.
   */
  getNextBatch() {
    if (this.#currentOffset >= this.#shuffledUnusedItems.length) {
      return []; // No more items
    }
    const batch = this.#shuffledUnusedItems.slice(
      this.#currentOffset,
      this.#currentOffset + this.#batchSize
    );
    this.#currentOffset += batch.length;
    return batch;
  }

  /**
   * Checks if there are more unused media items to display.
   *
   * @returns {boolean} True if there are more items, false otherwise.
   */
  hasMore() {
    return this.#currentOffset < this.#shuffledUnusedItems.length;
  }

  /**
   * Gets the total count of all unused items managed by this handler.
   * @returns {number}
   */
  getTotalCount() {
    return this.#shuffledUnusedItems.length;
  }

  /**
   * Gets the current offset.
   * @returns {number}
   */
  getCurrentOffset() {
    return this.#currentOffset;
  }
}
