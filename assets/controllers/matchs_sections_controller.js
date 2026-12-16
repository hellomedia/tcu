import { Controller } from "@hotwired/stimulus";

/**
 * Planning par poules: a line of the summary card opens its section (admin/templates/group/_group.html.twig).
 *
 * The sections are <details> elements, folded by default. A link to them would not open them in every
 * browser, hence this controller: open the section, then bring it into view.
 */
export default class extends Controller {
    static targets = ["section"];

    open(event) {
        const key = event.currentTarget.dataset.section;
        const section = this.sectionTargets.find((target) => target.dataset.section === key);

        if (!section) {
            return;
        }

        section.open = true;
        section.scrollIntoView({ behavior: "smooth", block: "nearest" });
    }
}
