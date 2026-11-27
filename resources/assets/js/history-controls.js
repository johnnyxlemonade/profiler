/*!
 * Lemonade Profiler History Controls
 *
 * Enhances bounded history filter selects with local keyboard-accessible search
 *
 * @link      https://lemonadeframework.cz/
 * @author    Honza Mudrak <honzamudrak@gmail.com>
 * @copyright Copyright (c) 2026 Honza Mudrak. All rights reserved.
 * @license   Apache-2.0 - see LICENSE
 */

/**
 * Enhances one native single select while retaining it as the form value source
 */
class HistorySelect {
    /**
     * Creates the local searchable select controller
     *
     * @param {HTMLSelectElement} select
     */
    constructor(select) {
        this.select = select;
        this.searchable = select.hasAttribute("data-profiler-searchable");
        this.root = document.createElement("div");
        this.trigger = document.createElement("button");
        this.dropdown = document.createElement("div");
        this.search = this.searchable ? document.createElement("input") : null;
        this.results = document.createElement("div");
    }

    /**
     * Builds controls and connects page-lifetime listeners
     *
     * @returns {void}
     */
    mount() {
        this.root.className = "history-select";
        this.select.before(this.root);
        this.root.append(this.select);
        this.select.classList.add("history-select-native");

        this.trigger.type = "button";
        this.trigger.className = "history-select-trigger";
        this.trigger.setAttribute("aria-haspopup", "listbox");
        this.trigger.setAttribute("aria-expanded", "false");
        this.root.append(this.trigger);

        this.dropdown.className = "history-select-dropdown";
        this.dropdown.hidden = true;
        this.root.append(this.dropdown);

        if (this.search !== null) {
            this.search.type = "search";
            this.search.className = "history-select-search";
            this.search.placeholder =
                this.select.dataset.searchPlaceholder ?? "";
            this.search.setAttribute("aria-label", this.search.placeholder);
            this.dropdown.append(this.search);
        }

        this.results.className = "history-select-results";
        this.results.setAttribute("role", "listbox");
        this.dropdown.append(this.results);

        this.trigger.addEventListener("click", () => this.toggle());
        this.trigger.addEventListener("keydown", (event) =>
            this.handleTriggerKeydown(event),
        );
        this.search?.addEventListener("input", () => this.renderOptions());
        this.search?.addEventListener("keydown", (event) =>
            this.handleSearchKeydown(event),
        );
        this.results.addEventListener("keydown", (event) =>
            this.handleResultsKeydown(event),
        );
        document.addEventListener("click", (event) => this.closeOutside(event));
        this.select.addEventListener("change", () => {
            this.renderValue();
            this.renderOptions();
        });

        this.renderValue();
        this.renderOptions();
    }

    /**
     * Opens or closes the option dropdown
     *
     * @returns {void}
     */
    toggle() {
        if (this.dropdown.hidden) {
            this.open();
            return;
        }

        this.close();
    }

    /**
     * Opens the dropdown and focuses its search field
     *
     * @returns {void}
     */
    open() {
        this.dropdown.hidden = false;
        this.root.classList.add("is-open");
        this.trigger.setAttribute("aria-expanded", "true");
        if (this.search !== null) {
            this.search.focus();
            this.search.select();
            return;
        }

        const selected = this.results.querySelector('[aria-selected="true"]');
        (
            selected ??
            this.results.querySelector("[data-history-select-option]")
        )?.focus();
    }

    /**
     * Closes the dropdown without changing the native value
     *
     * @returns {void}
     */
    close() {
        this.dropdown.hidden = true;
        this.root.classList.remove("is-open");
        this.trigger.setAttribute("aria-expanded", "false");
    }

    /**
     * Closes an open dropdown when interaction leaves this component
     *
     * @param {MouseEvent} event
     * @returns {void}
     */
    closeOutside(event) {
        if (event.target instanceof Node && !this.root.contains(event.target)) {
            this.close();
        }
    }

    /**
     * Opens the select through its standard keyboard controls
     *
     * @param {KeyboardEvent} event
     * @returns {void}
     */
    handleTriggerKeydown(event) {
        if (["ArrowDown", "Enter", " "].includes(event.key)) {
            event.preventDefault();
            this.open();
        }
    }

    /**
     * Handles escape and first-result keyboard selection
     *
     * @param {KeyboardEvent} event
     * @returns {void}
     */
    handleSearchKeydown(event) {
        if (event.key === "Escape") {
            event.preventDefault();
            this.close();
            this.trigger.focus();
            return;
        }

        if (event.key === "ArrowDown") {
            event.preventDefault();
            this.results.querySelector("[data-history-select-option]")?.focus();
            return;
        }

        if (event.key === "Enter") {
            event.preventDefault();
            this.results.querySelector("[data-history-select-option]")?.click();
        }
    }

    /**
     * Moves keyboard focus within the currently visible result buttons
     *
     * @param {KeyboardEvent} event
     * @returns {void}
     */
    handleResultsKeydown(event) {
        if (event.key === "Escape") {
            event.preventDefault();
            this.close();
            this.trigger.focus();
            return;
        }

        if (!["ArrowDown", "ArrowUp", "Home", "End"].includes(event.key)) {
            return;
        }

        const options = [
            ...this.results.querySelectorAll("[data-history-select-option]"),
        ];
        const current = options.indexOf(event.target);
        if (current === -1 || options.length === 0) {
            return;
        }

        event.preventDefault();
        let target = current;
        if (event.key === "Home") {
            target = 0;
        } else if (event.key === "End") {
            target = options.length - 1;
        } else {
            const direction = event.key === "ArrowDown" ? 1 : -1;
            target = (current + direction + options.length) % options.length;
        }
        options[target]?.focus();
    }

    /**
     * Displays the current native option in the custom trigger
     *
     * @returns {void}
     */
    renderValue() {
        this.trigger.replaceChildren();
        const label = document.createElement("span");
        label.textContent = this.select.selectedOptions[0]?.textContent ?? "";
        this.trigger.append(label);

        const indicator = document.createElement("span");
        indicator.className = "history-select-indicator";
        indicator.setAttribute("aria-hidden", "true");
        this.trigger.append(indicator);
    }

    /**
     * Rebuilds visible groups and options for the local search query
     *
     * @returns {void}
     */
    renderOptions() {
        const query =
            this.search === null
                ? ""
                : HistorySelect.normalize(this.search.value);
        this.results.replaceChildren();
        let optionCount = 0;

        for (const child of this.select.children) {
            if (child instanceof HTMLOptGroupElement) {
                optionCount += this.renderGroup(child, query);
                continue;
            }

            if (
                child instanceof HTMLOptionElement &&
                this.matches(child, query)
            ) {
                this.results.append(this.optionButton(child));
                ++optionCount;
            }
        }

        if (optionCount === 0) {
            const empty = document.createElement("span");
            empty.className = "history-select-empty";
            empty.textContent = this.select.dataset.noResults ?? "";
            this.results.append(empty);
        }
    }

    /**
     * Renders one option group only when it contains matching options
     *
     * @param {HTMLOptGroupElement} group
     * @param {string} query
     * @returns {number}
     */
    renderGroup(group, query) {
        const options = [...group.children].filter(
            (option) =>
                option instanceof HTMLOptionElement &&
                this.matches(option, query),
        );
        if (options.length === 0) {
            return 0;
        }

        const label = document.createElement("span");
        label.className = "history-select-group";
        label.textContent = group.label;
        this.results.append(label);
        for (const option of options) {
            this.results.append(this.optionButton(option));
        }

        return options.length;
    }

    /**
     * Reports whether one native option matches the normalized query
     *
     * @param {HTMLOptionElement} option
     * @param {string} query
     * @returns {boolean}
     */
    matches(option, query) {
        return (
            query === "" ||
            HistorySelect.normalize(
                `${option.value} ${option.textContent}`,
            ).includes(query)
        );
    }

    /**
     * Creates one interactive option backed by the native select value
     *
     * @param {HTMLOptionElement} option
     * @returns {HTMLButtonElement}
     */
    optionButton(option) {
        const button = document.createElement("button");
        button.type = "button";
        button.className = "history-select-option";
        button.setAttribute(
            "aria-selected",
            option.selected ? "true" : "false",
        );
        button.setAttribute("role", "option");
        button.setAttribute("data-history-select-option", "");
        button.textContent = option.textContent;
        button.addEventListener("click", () => {
            this.select.value = option.value;
            this.select.dispatchEvent(new Event("change", { bubbles: true }));
            this.close();
            this.trigger.focus();
        });

        return button;
    }

    /**
     * Normalizes searchable labels without case or accent sensitivity
     *
     * @param {string} value
     * @returns {string}
     */
    static normalize(value) {
        return value
            .trim()
            .toLocaleLowerCase()
            .normalize("NFD")
            .replace(/\p{M}+/gu, "");
    }
}

/**
 * Enhances every declared history select on the current page
 *
 * @returns {void}
 */
function mountHistorySelects() {
    for (const select of document.querySelectorAll(
        "select[data-profiler-select]",
    )) {
        if (select instanceof HTMLSelectElement) {
            new HistorySelect(select).mount();
        }
    }
}

mountHistorySelects();
