// @ts-check
class ExplorePage {
  /** @param {import('@playwright/test').Page} page */
  constructor(page) {
    this.page = page;
    this.searchInput = page.locator('input[name="q"]').first();
  }

  async goto(query = '') {
    await this.page.goto(query ? `/?${query}` : '/');
  }

  async gotoSchedule(query = '') {
    await this.page.goto(query ? `/schedule?${query}` : '/schedule');
  }

  /** @param {string} movieId */
  async gotoMovieDetail(movieId) {
    await this.page.goto(`/movie/${movieId}`);
  }
}

module.exports = { ExplorePage };
