import { Controller } from '@hotwired/stimulus';

/*
 * Sets the width of a Bootstrap progress bar from a percentage.
 * Usage: <div class="progress-bar" data-controller="progress" data-progress-percent-value="42"></div>
 * The width is set here instead of an inline style="" so the page stays
 * compatible with a strict Content-Security-Policy.
 */
export default class extends Controller {
    static values = { percent: Number };

    connect() {
        // Keep the bar between 0 and 100 %
        const percent = Math.min(100, Math.max(0, this.percentValue));
        this.element.style.width = `${percent}%`;
    }
}
