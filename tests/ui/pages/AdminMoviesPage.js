// @ts-check
class AdminMoviesPage {
  /** @param {import('@playwright/test').Page} page */
  constructor(page) {
    this.page = page;
  }

  async goto() {
    await this.page.goto('/admin/movies');
  }

  async gotoPricing() {
    await this.page.goto('/admin/pricing');
  }

  async gotoRooms() {
    await this.page.goto('/admin/rooms');
  }

  async gotoReports() {
    await this.page.goto('/admin/reports');
  }
}

module.exports = { AdminMoviesPage };
