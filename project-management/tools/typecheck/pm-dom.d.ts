// The scripts read elements from querySelector() / getElementById() / event.target and use them
// as the html elements they are (an input's value, a select's options ...) without a cast at each
// place. This file says so once: the members below are on every Element, and event.target is an
// Element. It is a loose view of the DOM, for the type check only (not part of the plugin).
// Everything else is still checked: names that do not exist, typos of functions and properties,
// the number of arguments, and the rest of the DOM.

interface Element {
    hidden: boolean;
    style: CSSStyleDeclaration;
    dataset: DOMStringMap;
    title: string;
    innerText: string;
    isContentEditable: boolean;
    offsetHeight: number;
    offsetWidth: number;
    offsetLeft: number;
    offsetTop: number;
    offsetParent: Element | null;
    focus(options?: FocusOptions): void;
    blur(): void;
    click(): void;
    // form controls (input, select, textarea, button)
    value: any;
    checked: boolean;
    indeterminate: boolean;
    disabled: boolean;
    readOnly: boolean;
    placeholder: string;
    multiple: boolean;
    type: string;
    files: FileList | null;
    options: HTMLOptionsCollection;
    selectionStart: number | null;
    selectionEnd: number | null;
    select(): void;
    add(element: HTMLOptionElement | HTMLOptGroupElement, before?: HTMLElement | number | null): void;
    // a, img, option
    href: any;
    src: any;
    text: string;
    complete: boolean;
}

interface EventTarget {
    closest<E extends Element = Element>(selectors: string): E | null;
    matches(selectors: string): boolean;
    getAttribute(qualifiedName: string): string | null;
    readonly tagName: string;
    readonly classList: DOMTokenList;
    id: string;
    isContentEditable: boolean;
    checked: boolean;
    click(): void;
}
