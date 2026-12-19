/**
 * Ids of the branches to open so that the matches of a search are visible.
 *
 * v-treeview hides what does not match but leaves the parents of a match closed.
 * Stops after maxMatches: the tree draws every row in an open branch, and there can be
 * thousands of collections.
 */
function collectionBranchesWithMatches(collections, search, maxMatches = 200) {
    const text = (search || '').trim().toLocaleLowerCase();
    const open = new Set();
    let matches = 0;

    const visit = function(items, parents) {
        for (const item of items || []) {
            if (matches >= maxMatches) {
                return;
            }
            if (parents.length && String(item.title).toLocaleLowerCase().indexOf(text) > -1) {
                matches++;
                parents.forEach(function(id) { open.add(id); });
            }
            if (item.items && item.items.length) {
                visit(item.items, parents.concat(item.id));
            }
        }
    };

    if (text) {
        visit(collections, []);
    }
    return Array.from(open);
}
