export const ROLE_LABELS = {
    owner: "Владелец",
    administrator: "Администратор",
    kitchen: "Кухня",
    courier: "Курьер",
};

/** @param {string|null|undefined} role */
export function roleLabel(role) {
    if (typeof role !== "string" || role === "") {
        return "";
    }
    return ROLE_LABELS[role] ?? role;
}
