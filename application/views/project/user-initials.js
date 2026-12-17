/**
 * Initials for the small avatars: "John Doe" is JD, a username with one word is its first two letters.
 * user: { display_name, username, email }
 */
function userInitials(user) {
    const name = String(user.display_name || user.username || user.email || '?').trim();
    const words = name.split(/\s+/);
    const initials = words.length > 1 ? Array.from(words[0])[0] + Array.from(words[words.length - 1])[0] : name.substring(0, 2);
    return initials.toUpperCase();
}
