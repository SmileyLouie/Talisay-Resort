# Talisay Housekeeping (staff mobile)

Flutter app for **housekeeping staff only**. Guests use `talisay-client`.

## Features

- Staff login (email or Staff ID) via `/api/mobile/staff/login`
- Home dashboard (open tasks, dirty rooms, requests)
- Task board with status updates + optional after photos
- Resort map with unit readiness pins
- Open guest housekeeping requests

## Run

```bash
cd talisay-housekeeping
flutter pub get
flutter run --dart-define=API_BASE=http://192.168.x.x:8000
```

Android emulator default API base is `http://10.0.2.2:8000`.

## Staff access

Only active staff with housekeeping **view** permission (or admin) can sign in.
Task assignment stays on the admin web File Maintenance page.
