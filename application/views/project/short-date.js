/**
 * "12 min ago", "2 h ago", "Yesterday", "Nov 21" or "Nov 21, 2025"
 *
 * date: a moment; t: the $t function of the component
 */
function shortDate(date, t) {
    const now = moment();
    const minutes = now.diff(date, 'minutes');

    if (minutes < 1) {
        return t('time_just_now');
    }
    if (minutes < 60) {
        return t('time_minutes_ago', {count: minutes});
    }
    if (date.isSame(now, 'day')) {
        return t('time_hours_ago', {count: now.diff(date, 'hours')});
    }
    if (date.isSame(now.clone().subtract(1, 'day'), 'day')) {
        return t('time_yesterday');
    }
    return date.format(date.isSame(now, 'year') ? 'MMM D' : 'MMM D, YYYY');
}
