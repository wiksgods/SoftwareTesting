// @ts-check
class BookingPage {
  /** @param {import('@playwright/test').Page} page */
  constructor(page) {
    this.page = page;
    this.seatMapPanel = page.locator('#seat-map-panel');
    this.showtimeConfirmation = page.locator('#seat-showtime-confirmation');
  }

  /** @param {string} showtimeId */
  async gotoSeats(showtimeId) {
    await this.page.goto(`/booking/${showtimeId}/seats`);
  }

  /** @param {string} seatCode */
  seatButton(seatCode) {
    return this.page.locator(`[data-seat-code="${seatCode}"], button[aria-label*="${seatCode}"]`).first();
  }
}

module.exports = { BookingPage };
