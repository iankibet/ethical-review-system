// Selection rules for a module's permission tree (any depth). A node's slug is
// its full dotted path inside the module ("approvals.stage_one.approve").
//
//  - ticking a node grants it, everything below it, and every ancestor
//    (a sub-permission is useless without the area it lives in)
//  - unticking a node removes it and everything below it
//  - a node is "partial" when it is granted but some descendant is not

export const descendantsOf = (node) => node.children.flatMap((child) => [child.slug, ...descendantsOf(child)]);

export const ancestorsOf = (slug) => {
    const parts = slug.split('.');
    return parts.slice(0, -1).map((_, index) => parts.slice(0, index + 1).join('.'));
};

export const flatten = (nodes) => nodes.flatMap((node) => [node, ...flatten(node.children)]);

export function toggleNode(selected, node) {
    const set = new Set(selected);
    const branch = [node.slug, ...descendantsOf(node)];
    if (set.has(node.slug)) {
        branch.forEach((slug) => set.delete(slug));
    } else {
        [...branch, ...ancestorsOf(node.slug)].forEach((slug) => set.add(slug));
    }
    return [...set];
}

// 'all' | 'partial' | 'none' for a node, counting it and its descendants
export function nodeState(selected, node) {
    const branch = [node.slug, ...descendantsOf(node)];
    const granted = branch.filter((slug) => selected.includes(slug)).length;
    if (!granted) return 'none';
    return granted === branch.length ? 'all' : 'partial';
}

// 'all' | 'partial' | 'none' for a whole module
export function moduleState(selected, module) {
    if (!selected.length) return 'none';
    return selected.length >= module.permissions.length ? 'all' : 'partial';
}

export const sameSelection = (a = [], b = []) => a.length === b.length && [...a].sort().join('|') === [...b].sort().join('|');

export const matches = (text, query) => Boolean(query) && String(text ?? '').toLowerCase().includes(query);

// does this node (or anything below it) match the search?
export const nodeMatches = (node, query) => matches(node.label, query) || matches(node.slug, query) || node.children.some((child) => nodeMatches(child, query));
