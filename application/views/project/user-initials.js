/**
 * Initials for the small avatars: "John Doe" is JD, a username with one word is its first two letters.
 * user: { display_name, username } — email is not shown in collaborator UIs.
 */
function userInitials(user) {
    const name = String(user.display_name || user.username || '?').trim();
    const words = name.split(/\s+/);
    const initials = words.length > 1 ? Array.from(words[0])[0] + Array.from(words[words.length - 1])[0] : name.substring(0, 2);
    return initials.toUpperCase();
}

/** First and last name, or the username when the profile has no name */
function userLabel(user) {
    return (user && (user.display_name || user.username)) || '';
}

/** Client-side filter for cached picker items (server search already matched email silently) */
function userMatches(user, query) {
    const text = String(query || '').trim().toLowerCase();
    return [user.display_name, user.username].some(function(value) {
        return String(value || '').toLowerCase().indexOf(text) !== -1;
    });
}
