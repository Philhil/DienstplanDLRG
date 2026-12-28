/**
 * Start and end of the native date fields (<input type="datetime-local">).
 *
 * On the start field:
 *   data-end="#id"       the end can not be before the start
 *   data-minutes="180"   default duration, the end follows the start (without: the end is never changed)
 *   data-latest="#id"    this field can not be after the start
 */
(function () {
    // The fields have no time zone, so calculate in UTC. Otherwise the change to summer time would move the end.
    function toMinutes(value) {
        return value ? Date.parse(value + 'Z') / 60000 : NaN;
    }

    function toValue(minutes) {
        return new Date(minutes * 60000).toISOString().slice(0, 16);
    }

    document.querySelectorAll('input[data-end]').forEach(function (start) {
        var end = document.querySelector(start.dataset.end);
        var latest = start.dataset.latest ? document.querySelector(start.dataset.latest) : null;
        var follows = !!start.dataset.minutes;
        var minutes = parseInt(start.dataset.minutes, 10);
        var endChanged = false;

        // an entry that is edited keeps its own duration, and stays without an end if it has none
        if (start.value) {
            if (toMinutes(end.value) > toMinutes(start.value)) {
                minutes = toMinutes(end.value) - toMinutes(start.value);
            } else if (!end.value) {
                endChanged = true;
            }
        }

        function setLimits() {
            end.min = start.value || start.min;
            if (latest) {
                latest.max = start.value || start.max;
            }
        }

        // While a year is typed the browser reports 0002, 0020, 0202 and 2026, so this runs several times
        start.addEventListener('change', function () {
            if (follows && start.value) {
                // an end entered by hand is only moved if it would be before the start
                if (!endChanged || (end.value && end.value <= start.value)) {
                    end.value = toValue(toMinutes(start.value) + minutes);
                }
            }
            setLimits();
        });

        end.addEventListener('change', function () {
            endChanged = true;
        });

        setLimits();
    });
})();
