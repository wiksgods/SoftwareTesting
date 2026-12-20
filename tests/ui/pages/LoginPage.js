// @ts-check
class LoginPage {
  /** @param {import('@playwright/test').Page} page */
  constructor(page) {
    this.page = page;
    this.identifierInput = page.locator('#login-identifier');
    this.passwordInput = page.locator('#login-password-input');
    this.submitButton = page.locator('button[type="submit"]');
  }

  async goto() {
    await this.page.goto('/auth/login');
  }

  /**
   * @param {string} identifier
   * @param {string} password
   */
  async loginAs(identifier, password) {
    await this.goto();
    await this.identifierInput.fill(identifier);
    await this.passwordInput.fill(password);
    await this.submitButton.click();
  }
}

module.exports = { LoginPage };
