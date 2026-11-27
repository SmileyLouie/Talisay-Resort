# Mobile APK releases

Built Android APKs for Capstone demos.

## Apps

| File | App | Who uses it |
|------|-----|-------------|
| `talisay-client-guest.apk` | Guest / tourist app | Checked-in guests (bookings + housekeeping request) |
| `talisay-housekeeping-staff.apk` | Housekeeping staff app | Housekeeping attendants only |

## Default API

Release builds currently point at:

`http://192.168.0.115:8000`

Change LAN IP at build time:

```bash
flutter build apk --release --no-tree-shake-icons --dart-define=API_BASE=http://YOUR_IP:8000
```

Or set the server address inside each app’s settings/login screen.

## Staff login

Use an active staff account with housekeeping access, e.g. email or Staff ID + password.

## Guest housekeeping

On **My bookings**, checked-in stays show a **Housekeeping** action (also on the trip detail page).
