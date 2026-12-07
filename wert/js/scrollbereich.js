/*
 * scrollbereich.js (4.9.8)
 * Der Inhaltsbereich #hauptinhalt scrollt selbst (overflow-y: auto) und hat
 * tabindex="-1" als Ziel des Sprunglinks. Steht darin nichts, was per Tab
 * erreichbar ist (etwa System-Information, Login-Security), konnte man ihn
 * mit der Tastatur nicht scrollen (WCAG 2.1.1, axe: scrollable-region-focusable).
 * Dann kommt der Bereich selbst in die Tab-Reihenfolge.
 */
(function () {
    function pruefen() {
        var b = document.getElementById('hauptinhalt');
        if (!b) { return; }
        var scrollt = b.scrollHeight > b.clientHeight + 1;
        var ziel = b.querySelector('a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])');
        if (scrollt && !ziel) {
            b.setAttribute('tabindex', '0');
        } else if (b.getAttribute('tabindex') === '0') {
            b.setAttribute('tabindex', '-1');
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', pruefen);
    } else {
        pruefen();
    }
    window.addEventListener('resize', pruefen);
})();
