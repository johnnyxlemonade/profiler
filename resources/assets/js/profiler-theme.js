/*!
 * Lemonade Profiler Theme
 *
 * Applies and persists the standalone profiler color theme
 *
 * @link      https://lemonadeframework.cz/
 * @author    Honza Mudrak <honzamudrak@gmail.com>
 * @copyright Copyright (c) 2026 Honza Mudrak. All rights reserved.
 * @license   Apache-2.0 - see LICENSE
 */

/**
 * Resolves, applies and persists the profiler color theme
 */
class ProfilerTheme {
    static STORAGE_KEY = "lemonade.profiler.theme";

    /**
     * Applies the stored or system theme before the page body is rendered
     *
     * @returns {void}
     */
    static initialize() {
        this.apply(this.read() ?? this.systemTheme());

        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", () => this.mount());
        } else {
            this.mount();
        }

        window
            .matchMedia("(prefers-color-scheme: dark)")
            .addEventListener("change", () => {
                if (this.read() === null) {
                    this.apply(this.systemTheme());
                }
            });
    }

    /**
     * Connects every theme toggle rendered on the current page
     *
     * @returns {void}
     */
    static mount() {
        for (const button of document.querySelectorAll(
            "[data-profiler-theme-toggle]",
        )) {
            if (!(button instanceof HTMLButtonElement)) {
                continue;
            }

            button.addEventListener("click", () => this.toggle());
        }

        this.updateControls(this.currentTheme());
    }

    /**
     * Switches between explicit light and dark preferences
     *
     * @returns {void}
     */
    static toggle() {
        const theme = this.currentTheme() === "dark" ? "light" : "dark";

        try {
            window.localStorage.setItem(this.STORAGE_KEY, theme);
        } catch {
            // Theme persistence is optional when browser storage is unavailable
        }

        this.apply(theme);
    }

    /**
     * Reads one valid stored theme preference
     *
     * @returns {"light"|"dark"|null}
     */
    static read() {
        try {
            const theme = window.localStorage.getItem(this.STORAGE_KEY);

            return theme === "light" || theme === "dark" ? theme : null;
        } catch {
            return null;
        }
    }

    /**
     * Resolves the current operating system color preference
     *
     * @returns {"light"|"dark"}
     */
    static systemTheme() {
        return window.matchMedia("(prefers-color-scheme: dark)").matches
            ? "dark"
            : "light";
    }

    /**
     * Returns the theme currently applied to the root element
     *
     * @returns {"light"|"dark"}
     */
    static currentTheme() {
        return document.documentElement.dataset.profilerTheme === "dark"
            ? "dark"
            : "light";
    }

    /**
     * Applies one resolved theme and refreshes accessible toggle labels
     *
     * @param {"light"|"dark"} theme
     * @returns {void}
     */
    static apply(theme) {
        document.documentElement.dataset.profilerTheme = theme;
        this.updateControls(theme);
    }

    /**
     * Updates icons and action labels for every mounted theme toggle
     *
     * @param {"light"|"dark"} theme
     * @returns {void}
     */
    static updateControls(theme) {
        for (const button of document.querySelectorAll(
            "[data-profiler-theme-toggle]",
        )) {
            if (!(button instanceof HTMLButtonElement)) {
                continue;
            }

            const label =
                theme === "dark"
                    ? button.dataset.lightLabel
                    : button.dataset.darkLabel;
            if (label !== undefined) {
                button.setAttribute("aria-label", label);
                button.title = label;
            }
        }
    }
}

ProfilerTheme.initialize();
