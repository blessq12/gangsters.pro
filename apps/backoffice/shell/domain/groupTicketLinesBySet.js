/**
 * Группировка линий кухонного тикета по set_ref (порядок первого появления).
 *
 * @typedef {Record<string, unknown>} TicketLine
 * @typedef {{ type: "set", key: string, set_id: number|null, set_name: string, lines: TicketLine[] }} SetSection
 * @typedef {{ type: "single", key: string, line: TicketLine }} SingleSection
 * @typedef {SetSection|SingleSection} TicketLineSection
 */

/**
 * @param {unknown} value
 * @returns {string|null}
 */
export function ticketLineSetRef(value) {
    if (typeof value !== "string") {
        return null;
    }
    const trimmed = value.trim();
    return trimmed !== "" ? trimmed : null;
}

/**
 * @param {TicketLine[]|null|undefined} lines
 * @returns {TicketLineSection[]}
 */
export function groupTicketLinesBySet(lines) {
    const list = Array.isArray(lines) ? lines : [];
    /** @type {TicketLineSection[]} */
    const sections = [];

    for (const line of list) {
        if (!line || typeof line !== "object") {
            continue;
        }
        const setRef = ticketLineSetRef(line.set_ref);
        if (!setRef) {
            sections.push({
                type: "single",
                key: `line:${line.id ?? line.product_id ?? sections.length}`,
                line,
            });
            continue;
        }

        const last = sections[sections.length - 1];
        if (last && last.type === "set" && last.key === setRef) {
            last.lines.push(line);
            continue;
        }

        const setIdRaw = line.set_id;
        const setId =
            typeof setIdRaw === "number" && Number.isFinite(setIdRaw) && setIdRaw > 0
                ? setIdRaw
                : null;

        sections.push({
            type: "set",
            key: setRef,
            set_id: setId,
            set_name: String(line.set_name || "Набор"),
            lines: [line],
        });
    }

    return sections;
}

/**
 * @param {TicketLine[]|null|undefined} groupLines
 * @returns {{ packed: number, total: number, complete: boolean }}
 */
export function setPackedProgress(groupLines) {
    const list = Array.isArray(groupLines) ? groupLines : [];
    const total = list.length;
    const packed = list.filter((line) => Boolean(line?.packed_by)).length;
    return {
        packed,
        total,
        complete: total > 0 && packed === total,
    };
}

/**
 * @param {TicketLine[]|null|undefined} groupLines
 */
export function isSetGroupPacked(groupLines) {
    return setPackedProgress(groupLines).complete;
}

/**
 * Превью позиций тикета для таблицы очереди «Заказы».
 * Наборы сворачивает в «Набор „X“ (A, B)», одиночные — «имя × qty».
 *
 * @param {TicketLine[]|null|undefined} lines
 * @param {number} [maxLen=96]
 */
export function formatTicketLinesPreview(lines, maxLen = 96) {
    const sections = groupTicketLinesBySet(lines);
    if (sections.length === 0) {
        return "—";
    }

    /** @type {string[]} */
    const parts = [];
    for (const section of sections) {
        if (section.type === "set") {
            const memberNames = section.lines
                .map((line) => String(line.name || `Позиция #${line.product_id || "?"}`))
                .filter(Boolean);
            const shown = memberNames.slice(0, 3);
            const extra = memberNames.length - shown.length;
            const members =
                shown.join(", ") + (extra > 0 ? ` +${extra}` : "");
            parts.push(
                members
                    ? `Набор «${section.set_name}» (${members})`
                    : `Набор «${section.set_name}»`,
            );
            continue;
        }

        const line = section.line;
        const name = String(line.name || `Позиция #${line.product_id || "?"}`);
        const qty = line.quantity ?? 1;
        parts.push(`${name} × ${qty}`);
    }

    let text = parts.join(" · ");
    if (text.length > maxLen) {
        text = `${text.slice(0, Math.max(0, maxLen - 1)).trimEnd()}…`;
    }
    return text;
}
