/**
 * Есть ли у HTML-документа осмысленный текст (не пустой RichEditor).
 */
export function hasDocumentBody(content) {
    if (content == null) return false;
    const s = String(content);
    return (
        s
            .replace(/<[^>]*>/g, " ")
            .replace(/&nbsp;/gi, " ")
            .replace(/\s+/g, " ")
            .trim().length > 0
    );
}

/**
 * Вложенная блокировка скролла страницы (search / dock / модалки).
 * depth counter: несколько оверлеев не затирают стили друг друга.
 * iOS/PWA: html+body overflow, position:fixed + restore scrollY, overscroll-behavior.
 */
let depth = 0;

/** @type {{
 *   htmlOverflow: string,
 *   htmlOverscroll: string,
 *   bodyOverflow: string,
 *   bodyOverscroll: string,
 *   bodyPosition: string,
 *   bodyTop: string,
 *   bodyLeft: string,
 *   bodyRight: string,
 *   bodyWidth: string,
 *   scrollY: number,
 * } | null} */
let saved = null;

export function pushBodyScrollLock() {
    if (typeof document === "undefined") return;

    if (depth === 0) {
        const html = document.documentElement;
        const body = document.body;
        const scrollY = window.scrollY || window.pageYOffset || 0;

        saved = {
            htmlOverflow: html.style.overflow,
            htmlOverscroll: html.style.overscrollBehavior,
            bodyOverflow: body.style.overflow,
            bodyOverscroll: body.style.overscrollBehavior,
            bodyPosition: body.style.position,
            bodyTop: body.style.top,
            bodyLeft: body.style.left,
            bodyRight: body.style.right,
            bodyWidth: body.style.width,
            scrollY,
        };

        html.style.overflow = "hidden";
        html.style.overscrollBehavior = "none";
        body.style.overflow = "hidden";
        body.style.overscrollBehavior = "none";
        body.style.position = "fixed";
        body.style.top = `-${scrollY}px`;
        body.style.left = "0";
        body.style.right = "0";
        body.style.width = "100%";
    }

    depth += 1;
}

export function popBodyScrollLock() {
    if (typeof document === "undefined") return;
    if (depth === 0) return;

    depth -= 1;

    if (depth !== 0 || !saved) {
        return;
    }

    const html = document.documentElement;
    const body = document.body;
    const { scrollY, ...styles } = saved;
    saved = null;

    html.style.overflow = styles.htmlOverflow;
    html.style.overscrollBehavior = styles.htmlOverscroll;
    body.style.overflow = styles.bodyOverflow;
    body.style.overscrollBehavior = styles.bodyOverscroll;
    body.style.position = styles.bodyPosition;
    body.style.top = styles.bodyTop;
    body.style.left = styles.bodyLeft;
    body.style.right = styles.bodyRight;
    body.style.width = styles.bodyWidth;

    window.scrollTo(0, scrollY);
}
