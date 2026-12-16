/// How the salon calendar writes times for people: "17:45" or "5:45 PM". Set from
/// the signed-in user's choice when the calendar opens (calendar settings). A
/// plain static, like `Haptics.enabled`, so a label needs no lookup.
///
/// What the server reads goes through [hm], never through here.
class AppointmentClock {
  const AppointmentClock._();

  static bool twelveHour = false;
}

const int _day = 24 * 60;

String _two(int n) => n.toString().padLeft(2, '0');
String _meridiem(int minutes) => minutes % _day < _day ~/ 2 ? 'AM' : 'PM';
String _twelve(int minutes) => '${minutes % _day ~/ 60 % 12 == 0 ? 12 : minutes % _day ~/ 60 % 12}:${_two(minutes % 60)}';

int minuteOf(DateTime t) => t.hour * 60 + t.minute;

/// A minute of the day as people read it.
String clockOf(int minutes) => AppointmentClock.twelveHour
    ? '${_twelve(minutes)} ${_meridiem(minutes)}'
    : '${_two(minutes % _day ~/ 60)}:${_two(minutes % 60)}';

/// "10:00 – 10:45", "10:00 – 10:45 AM", "11:30 AM – 12:15 PM".
String clockRange(int from, int to) => AppointmentClock.twelveHour && _meridiem(from) == _meridiem(to)
    ? '${_twelve(from)} – ${clockOf(to)}'
    : '${clockOf(from)} – ${clockOf(to)}';

String timeText(DateTime t) => clockOf(minuteOf(t));
String timeRangeText(DateTime from, DateTime to) => clockRange(minuteOf(from), minuteOf(to));

/// An hour line of the grid: "17:00" or "5 PM".
String hourText(int hour) =>
    AppointmentClock.twelveHour ? '${hour % 12 == 0 ? 12 : hour % 12} ${_meridiem(hour * 60)}' : '${_two(hour)}:00';

/// "09:30" — as the server reads it.
String hm(DateTime t) => '${_two(t.hour)}:${_two(t.minute)}';
