"""Generate Talisay Beach Resort Smart Tourism — Full System Flow PPTX."""
from pathlib import Path

from pptx import Presentation
from pptx.dml.color import RGBColor
from pptx.enum.shapes import MSO_SHAPE
from pptx.enum.text import PP_ALIGN, MSO_ANCHOR
from pptx.util import Inches, Pt, Emu

OUT = Path(__file__).resolve().parent / "Talisay_Beach_Resort_Full_System_Flow.pptx"

# Resort palette (ocean / sand — not default purple)
NAVY = RGBColor(0x0C, 0x4A, 0x6E)
AZURE = RGBColor(0x02, 0x84, 0xC7)
SAND = RGBColor(0xC2, 0x8A, 0x4A)
INK = RGBColor(0x0F, 0x17, 0x2A)
MUTED = RGBColor(0x47, 0x55, 0x69)
WHITE = RGBColor(0xFF, 0xFF, 0xFF)
LIGHT = RGBColor(0xF0, 0xF9, 0xFF)
LINE = RGBColor(0xE2, 0xE8, 0xF0)
GREEN = RGBColor(0x04, 0x78, 0x57)
AMBER = RGBColor(0xB4, 0x53, 0x09)


def set_run(run, size=18, bold=False, color=INK, name="Calibri"):
    run.font.size = Pt(size)
    run.font.bold = bold
    run.font.color.rgb = color
    run.font.name = name


def add_bg(slide, color=WHITE):
    fill = slide.shapes.add_shape(
        MSO_SHAPE.RECTANGLE, Inches(0), Inches(0), Inches(13.333), Inches(7.5)
    )
    fill.line.fill.background()
    fill.fill.solid()
    fill.fill.fore_color.rgb = color
    # send to back
    spTree = slide.shapes._spTree
    sp = fill._element
    spTree.remove(sp)
    spTree.insert(2, sp)


def add_header_bar(slide, title, subtitle=None):
    bar = slide.shapes.add_shape(
        MSO_SHAPE.RECTANGLE, Inches(0), Inches(0), Inches(13.333), Inches(1.05)
    )
    bar.line.fill.background()
    bar.fill.solid()
    bar.fill.fore_color.rgb = NAVY
    accent = slide.shapes.add_shape(
        MSO_SHAPE.RECTANGLE, Inches(0), Inches(1.05), Inches(13.333), Inches(0.08)
    )
    accent.line.fill.background()
    accent.fill.solid()
    accent.fill.fore_color.rgb = SAND

    box = slide.shapes.add_textbox(Inches(0.5), Inches(0.22), Inches(12.3), Inches(0.7))
    tf = box.text_frame
    tf.word_wrap = True
    p = tf.paragraphs[0]
    run = p.add_run()
    run.text = title
    set_run(run, 26, True, WHITE)
    if subtitle:
        p2 = tf.add_paragraph()
        run2 = p2.add_run()
        run2.text = subtitle
        set_run(run2, 12, False, RGBColor(0xBA, 0xE6, 0xFD))


def add_footer(slide, page, total):
    box = slide.shapes.add_textbox(Inches(0.5), Inches(7.1), Inches(10), Inches(0.3))
    p = box.text_frame.paragraphs[0]
    run = p.add_run()
    run.text = "Talisay Beach Resort · Smart Tourism System · Capstone"
    set_run(run, 10, False, MUTED)
    num = slide.shapes.add_textbox(Inches(11.5), Inches(7.1), Inches(1.3), Inches(0.3))
    p = num.text_frame.paragraphs[0]
    p.alignment = PP_ALIGN.RIGHT
    run = p.add_run()
    run.text = f"{page} / {total}"
    set_run(run, 10, False, MUTED)


def add_text(slide, left, top, width, height, text, size=14, bold=False, color=INK, align=PP_ALIGN.LEFT):
    box = slide.shapes.add_textbox(Inches(left), Inches(top), Inches(width), Inches(height))
    tf = box.text_frame
    tf.word_wrap = True
    lines = text.split("\n") if isinstance(text, str) else text
    for i, line in enumerate(lines):
        p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
        p.alignment = align
        p.space_after = Pt(4)
        run = p.add_run()
        run.text = line
        set_run(run, size, bold, color)
    return box


def add_card(slide, left, top, width, height, title, body_lines, fill=LIGHT, title_color=NAVY):
    shape = slide.shapes.add_shape(
        MSO_SHAPE.ROUNDED_RECTANGLE, Inches(left), Inches(top), Inches(width), Inches(height)
    )
    shape.adjustments[0] = 0.08
    shape.fill.solid()
    shape.fill.fore_color.rgb = fill
    shape.line.color.rgb = LINE

    title_box = slide.shapes.add_textbox(
        Inches(left + 0.15), Inches(top + 0.12), Inches(width - 0.3), Inches(0.35)
    )
    p = title_box.text_frame.paragraphs[0]
    run = p.add_run()
    run.text = title
    set_run(run, 13, True, title_color)

    body = slide.shapes.add_textbox(
        Inches(left + 0.15), Inches(top + 0.45), Inches(width - 0.3), Inches(height - 0.55)
    )
    tf = body.text_frame
    tf.word_wrap = True
    for i, line in enumerate(body_lines):
        p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
        p.space_after = Pt(2)
        run = p.add_run()
        run.text = line
        set_run(run, 11, False, INK)


def add_flow_boxes(slide, items, top=1.4, box_w=2.0, box_h=0.85, gap=0.22, start_x=0.45):
    """Horizontal flow with arrows."""
    x = start_x
    for i, (label, color) in enumerate(items):
        shape = slide.shapes.add_shape(
            MSO_SHAPE.ROUNDED_RECTANGLE, Inches(x), Inches(top), Inches(box_w), Inches(box_h)
        )
        shape.adjustments[0] = 0.15
        shape.fill.solid()
        shape.fill.fore_color.rgb = color
        shape.line.fill.background()
        tf = shape.text_frame
        tf.word_wrap = True
        tf.paragraphs[0].alignment = PP_ALIGN.CENTER
        tf.paragraphs[0].space_before = Pt(8)
        run = tf.paragraphs[0].add_run()
        run.text = label
        set_run(run, 11, True, WHITE)
        if i < len(items) - 1:
            arrow = slide.shapes.add_shape(
                MSO_SHAPE.RIGHT_ARROW,
                Inches(x + box_w + 0.02),
                Inches(top + box_h / 2 - 0.12),
                Inches(0.18),
                Inches(0.24),
            )
            arrow.fill.solid()
            arrow.fill.fore_color.rgb = SAND
            arrow.line.fill.background()
        x += box_w + gap


def add_vflow(slide, items, left=0.5, top=1.35, width=5.8, row_h=0.55):
    for i, (step, text) in enumerate(items):
        y = top + i * (row_h + 0.12)
        badge = slide.shapes.add_shape(
            MSO_SHAPE.OVAL, Inches(left), Inches(y), Inches(0.42), Inches(0.42)
        )
        badge.fill.solid()
        badge.fill.fore_color.rgb = AZURE
        badge.line.fill.background()
        tf = badge.text_frame
        tf.paragraphs[0].alignment = PP_ALIGN.CENTER
        run = tf.paragraphs[0].add_run()
        run.text = str(step)
        set_run(run, 12, True, WHITE)

        box = slide.shapes.add_shape(
            MSO_SHAPE.ROUNDED_RECTANGLE,
            Inches(left + 0.55),
            Inches(y - 0.02),
            Inches(width),
            Inches(row_h),
        )
        box.adjustments[0] = 0.12
        box.fill.solid()
        box.fill.fore_color.rgb = LIGHT
        box.line.color.rgb = LINE
        tf = box.text_frame
        tf.word_wrap = True
        p = tf.paragraphs[0]
        run = p.add_run()
        run.text = text
        set_run(run, 12, False, INK)

        if i < len(items) - 1:
            connector = slide.shapes.add_shape(
                MSO_SHAPE.DOWN_ARROW,
                Inches(left + 0.12),
                Inches(y + 0.42),
                Inches(0.18),
                Inches(0.18),
            )
            connector.fill.solid()
            connector.fill.fore_color.rgb = SAND
            connector.line.fill.background()


def new_slide(prs):
    return prs.slides.add_slide(prs.slide_layouts[6])  # blank


def build():
    prs = Presentation()
    prs.slide_width = Inches(13.333)
    prs.slide_height = Inches(7.5)

    slides_meta = []

    def track(slide, title):
        slides_meta.append((slide, title))
        return slide

    # ── 1 Title ──
    s = track(new_slide(prs), "Title")
    add_bg(s, NAVY)
    band = s.shapes.add_shape(
        MSO_SHAPE.RECTANGLE, Inches(0), Inches(5.9), Inches(13.333), Inches(1.6)
    )
    band.fill.solid()
    band.fill.fore_color.rgb = RGBColor(0x07, 0x3B, 0x57)
    band.line.fill.background()
    add_text(s, 0.7, 2.0, 12, 0.6, "TALISAY BEACH RESORT", 18, True, SAND, PP_ALIGN.CENTER)
    add_text(s, 0.7, 2.55, 12, 1.0, "Smart Tourism System", 40, True, WHITE, PP_ALIGN.CENTER)
    add_text(
        s,
        0.7,
        3.6,
        12,
        0.6,
        "Full System Flow Presentation",
        20,
        False,
        RGBColor(0xBA, 0xE6, 0xFD),
        PP_ALIGN.CENTER,
    )
    add_text(
        s,
        0.7,
        6.25,
        12,
        0.8,
        "Capstone Project  ·  Laravel Web + Flutter Mobile  ·  Guest · Staff · Admin Portals\nBaybay City, Leyte",
        13,
        False,
        RGBColor(0xCB, 0xD5, 0xE1),
        PP_ALIGN.CENTER,
    )

    # ── 2 Agenda ──
    s = track(new_slide(prs), "Agenda")
    add_bg(s)
    add_header_bar(s, "Agenda", "What this presentation covers")
    agenda = [
        ("01", "System overview & architecture"),
        ("02", "User roles & dual portals"),
        ("03", "Guest journey: register → book → pay"),
        ("04", "Stay lifecycle: modify, extend, cancel"),
        ("05", "Front-desk / manual booking"),
        ("06", "Admin & staff operations"),
        ("07", "Payments, notifications, AI chatbot"),
        ("08", "Mobile app & automation"),
        ("09", "End-to-end flow summary"),
    ]
    for i, (num, label) in enumerate(agenda):
        col = i // 5
        row = i % 5
        x = 0.6 + col * 6.3
        y = 1.4 + row * 0.95
        add_card(s, x, y, 5.9, 0.8, num, [label], LIGHT, AZURE)

    # ── 3 Overview ──
    s = track(new_slide(prs), "Overview")
    add_bg(s)
    add_header_bar(s, "System Overview", "One resort platform for guests, staff, and administrators")
    add_card(
        s,
        0.5,
        1.4,
        4.0,
        5.2,
        "Purpose",
        [
            "Digitize resort operations for",
            "Talisay Beach Resort (Baybay City).",
            "",
            "• Online room & cottage booking",
            "• Hourly and nightly stays",
            "• Exclusive full-resort events",
            "• Multi-channel payments",
            "• Front-desk walk-in booking",
            "• Staff role-based access",
            "• AI concierge chatbot",
            "• Real-time notifications",
            "• Flutter guest mobile app",
        ],
    )
    add_card(
        s,
        4.7,
        1.4,
        4.0,
        5.2,
        "Tech Stack",
        [
            "Backend / Web",
            "• Laravel (PHP)",
            "• Blade + Alpine.js",
            "• MySQL",
            "",
            "Mobile",
            "• Flutter (Dart)",
            "• Guest client app",
            "",
            "Integrations",
            "• GCash / Card proof flow",
            "• Xendit (gateway-ready)",
            "• Gemini AI chatbot",
            "• Live notification pulse",
        ],
    )
    add_card(
        s,
        8.9,
        1.4,
        4.0,
        5.2,
        "Portals",
        [
            "Guest portal (:8000)",
            "• Marketing site & booking",
            "• My Bookings / Reviews",
            "",
            "Staff / Admin (:8001)",
            "• Dashboard & bookings",
            "• Payments & reports",
            "• File Maintenance",
            "• Settings & chatbot",
            "",
            "Mobile app",
            "• Parity with guest web",
            "• Book, pay, manage stay",
        ],
    )

    # ── 4 Architecture ──
    s = track(new_slide(prs), "Architecture")
    add_bg(s)
    add_header_bar(s, "High-Level Architecture", "How the pieces connect")
    add_flow_boxes(
        s,
        [
            ("Guest Web\n:8000", AZURE),
            ("Flutter\nMobile", NAVY),
            ("Laravel\nAPI + Web", SAND),
            ("MySQL\nDatabase", GREEN),
            ("Admin /\nStaff :8001", RGBColor(0x1E, 0x3A, 0x5F)),
        ],
        top=1.5,
        box_w=2.1,
        box_h=1.0,
        gap=0.35,
        start_x=0.55,
    )
    add_text(
        s,
        0.5,
        2.8,
        12.3,
        0.4,
        "Shared Laravel backend serves guest site, staff portal, REST API for mobile, and realtime notification pulse.",
        13,
        False,
        MUTED,
    )
    add_card(
        s,
        0.5,
        3.4,
        4.0,
        3.2,
        "Guest touchpoints",
        [
            "Landing, About, 360° Tour",
            "Rooms / Cottages / Activities",
            "Booking wizard + payment",
            "My Bookings, Reviews, Chatbot",
        ],
    )
    add_card(
        s,
        4.7,
        3.4,
        4.0,
        3.2,
        "Operations touchpoints",
        [
            "Dashboard KPIs & charts",
            "Bookings + Manual booking",
            "Payment verification / refunds",
            "Staff RBAC, Settings, FM",
        ],
    )
    add_card(
        s,
        8.9,
        3.4,
        4.0,
        3.2,
        "Automation",
        [
            "Hold / payment deadlines",
            "Expiration reminders",
            "No-show grace handling",
            "Live bell & page refresh",
        ],
    )

    # ── 5 Roles ──
    s = track(new_slide(prs), "Roles")
    add_bg(s)
    add_header_bar(s, "User Roles", "Who uses the system and what they can do")
    add_card(
        s,
        0.5,
        1.4,
        4.0,
        5.2,
        "Tourist / Guest",
        [
            "• Register & log in",
            "• Browse rooms & cottages",
            "• Book night / hour stays",
            "• Exclusive resort booking",
            "• Pay (Card / GCash)",
            "• Upload payment proof",
            "• Modify / extend / cancel",
            "• Leave reviews",
            "• Chat with AI concierge",
            "• Use Flutter mobile app",
        ],
        LIGHT,
        AZURE,
    )
    add_card(
        s,
        4.7,
        1.4,
        4.0,
        5.2,
        "Staff",
        [
            "• Log in on staff portal",
            "• Module permissions (RBAC)",
            "• View assigned bookings",
            "• Create manual / walk-in",
            "• Verify payments (if allowed)",
            "• Handle extensions / schedule",
            "• Duty status tracking",
            "• Limited File Maintenance",
            "• Receive desk notifications",
        ],
        LIGHT,
        SAND,
    )
    add_card(
        s,
        8.9,
        1.4,
        4.0,
        5.2,
        "Administrator",
        [
            "• Full dashboard & reports",
            "• Approve / reject bookings",
            "• Payments & refunds",
            "• Staff role management",
            "• File Maintenance lists",
            "• Settings & booking rules",
            "• AI chatbot knowledge",
            "• Reviews moderation",
            "• System notifications",
        ],
        LIGHT,
        NAVY,
    )

    # ── 6 Dual portal login ──
    s = track(new_slide(prs), "Login")
    add_bg(s)
    add_header_bar(s, "Access Flow", "Dual portal login & registration")
    add_vflow(
        s,
        [
            (1, "Open Guest site (:8000) or Staff portal (:8001)"),
            (2, "Guest: Register account OR Log in"),
            (3, "Staff/Admin: Log in with role credentials"),
            (4, "System checks role + account status"),
            (5, "Redirect to Tourist Dashboard / Admin Dashboard / Staff home"),
            (6, "Sidebar modules load based on RBAC permissions"),
        ],
        left=0.5,
        top=1.35,
        width=6.2,
    )
    add_card(
        s,
        7.5,
        1.4,
        5.3,
        5.2,
        "Security notes",
        [
            "• Role middleware (tourist / staff / admin)",
            "• Staff module + action permissions",
            "• Active / inactive account status",
            "• Profile changes may require OTP",
            "• Separate guest vs operations hosts",
            "",
            "Guest never sees admin tools.",
            "Staff only sees assigned modules.",
        ],
    )

    # ── 7 Guest booking ──
    s = track(new_slide(prs), "Online Booking")
    add_bg(s)
    add_header_bar(s, "Online Booking Flow", "Guest books a room or cottage on the web")
    add_flow_boxes(
        s,
        [
            ("Browse\nunits", AZURE),
            ("Pick stay\nnight/hour", NAVY),
            ("Guests &\ndetails", SAND),
            ("Pay\nmethod", GREEN),
            ("Submit\nproof", RGBColor(0x1E, 0x3A, 0x5F)),
            ("Pending /\nConfirmed", AZURE),
        ],
        top=1.35,
        box_w=1.85,
        box_h=0.95,
        gap=0.25,
        start_x=0.4,
    )
    add_card(
        s,
        0.5,
        2.6,
        6.0,
        4.0,
        "Steps in detail",
        [
            "1. Guest opens Booking / Rooms / Cottages",
            "2. Selects unit, dates or hourly slot, adults/children",
            "3. System checks availability & visitor capacity",
            "4. Chooses Online payment → Card or GCash",
            "5. Full or down payment plan (if enabled)",
            "6. Card: enter card UI fields + reference + receipt",
            "7. GCash: send to resort number/QR + 13-digit ref + receipt",
            "8. Booking created → hold timer until verified/paid",
            "9. Guest & admin/staff receive notifications",
        ],
    )
    add_card(
        s,
        6.7,
        2.6,
        6.1,
        4.0,
        "Exclusive full-resort path",
        [
            "• Separate “Full-resort booking” option",
            "• Locks whole property for event dates",
            "• Goes to admin approval when required",
            "• Same payment / proof pipeline",
            "• On approve: inventory locked for dates",
            "• On reject: guest notified with reason",
            "",
            "Also available from Manual Booking",
            "for walk-in / phone exclusive events.",
        ],
    )

    # ── 8 Payments ──
    s = track(new_slide(prs), "Payments")
    add_bg(s)
    add_header_bar(s, "Payment Methods Flow", "How money is captured and verified")
    add_card(
        s,
        0.5,
        1.35,
        4.0,
        5.3,
        "Guest online",
        [
            "Card",
            "• Card number / expiry / CVC (UI)",
            "• Only last 4 digits stored",
            "• Reference + receipt required",
            "",
            "GCash",
            "• Resort GCash name & number / QR",
            "• 13-digit reference",
            "• Receipt screenshot",
            "",
            "Optional down payment %",
            "Balance due at resort",
        ],
        LIGHT,
        AZURE,
    )
    add_card(
        s,
        4.7,
        1.35,
        4.0,
        5.3,
        "Desk / Manual",
        [
            "Cash on arrival",
            "• Desk-only (manual booking)",
            "• Collect at check-in",
            "",
            "Card / GCash at desk",
            "• Same proof channels",
            "• Staff may record cash collect",
            "",
            "Admin actions",
            "• Approve payment → Paid",
            "• Reject → ask again / cancel",
            "• Refund due / refunded",
            "• Collect remaining balance",
        ],
        LIGHT,
        SAND,
    )
    add_card(
        s,
        8.9,
        1.35,
        4.0,
        5.3,
        "Lifecycle",
        [
            "pending → waiting verification",
            "success → booking confirmed",
            "failed → proof rejected",
            "refunded → money returned",
            "",
            "Dashboard watches:",
            "• Payments to verify",
            "• Balance due",
            "• Refunds due",
            "",
            "Guest gets in-app + bell notice",
            "on every status change.",
        ],
        LIGHT,
        NAVY,
    )

    # ── 9 Stay lifecycle ──
    s = track(new_slide(prs), "Stay Lifecycle")
    add_bg(s)
    add_header_bar(s, "Stay Lifecycle", "After the booking exists")
    add_flow_boxes(
        s,
        [
            ("Pending", AMBER),
            ("Paid", GREEN),
            ("Checked in", AZURE),
            ("Checked out", NAVY),
            ("Completed", RGBColor(0x33, 0x41, 0x55)),
        ],
        top=1.35,
        box_w=2.15,
        box_h=0.75,
        gap=0.3,
        start_x=0.7,
    )
    add_text(s, 0.5, 2.25, 12, 0.35, "Alternate ends: Cancelled · Expired (hold timeout) · No-show", 12, False, MUTED)
    add_card(
        s,
        0.5,
        2.8,
        4.0,
        3.8,
        "Modify booking",
        [
            "• Change room/cottage",
            "• Add another unit",
            "• Adjust activities",
            "• Reschedule dates",
            "• Pay upgrade difference",
        ],
    )
    add_card(
        s,
        4.7,
        2.8,
        4.0,
        3.8,
        "Extend / schedule",
        [
            "• Request extra nights",
            "• Staff approval rules",
            "• Payment deadline on hold",
            "• Early/late schedule requests",
            "• (Policy-driven in Settings)",
        ],
    )
    add_card(
        s,
        8.9,
        2.8,
        4.0,
        3.8,
        "Cancel & refund",
        [
            "• Guest cancel (pending/paid)",
            "• Refund % by hours-before rules",
            "• Full / partial / last-minute",
            "• Admin records refund sent",
            "• Unit freed for others",
        ],
    )

    # ── 10 Manual booking ──
    s = track(new_slide(prs), "Manual Booking")
    add_bg(s)
    add_header_bar(s, "Front-Desk Manual Booking", "Walk-in or phone reservation by staff/admin")
    add_vflow(
        s,
        [
            (1, "Open Bookings → Manual Booking"),
            (2, "Choose Walk-in or Registered guest"),
            (3, "Select Room / Cottage (+ optional Activities)"),
            (4, "Set rate (night/hour), stay dates, guests"),
            (5, "Enter name & contact (or pick account)"),
            (6, "Choose payment (incl. Cash on arrival)"),
            (7, "Create booking — typically auto-approved/paid path at desk"),
        ],
        left=0.5,
        width=7.0,
    )
    add_card(
        s,
        8.2,
        1.4,
        4.6,
        5.2,
        "Why it matters",
        [
            "Covers guests who arrive without",
            "using the website or mobile app.",
            "",
            "• Same inventory / conflict checks",
            "• Multi-unit booking supported",
            "• Cash kept desk-only",
            "• Appears on guest My Bookings",
            "  if linked to registered user",
            "",
            "Fields are fillable in any order;",
            "a room/cottage is still required",
            "before Create booking.",
        ],
    )

    # ── 11 Admin ops ──
    s = track(new_slide(prs), "Admin Ops")
    add_bg(s)
    add_header_bar(s, "Admin & Staff Operations", "Day-to-day resort management")
    add_card(
        s,
        0.5,
        1.35,
        4.0,
        5.3,
        "Dashboard",
        [
            "Today: arrivals / departures",
            "Balance due / Refunds due",
            "Revenue & payments to verify",
            "In-house & new bookings",
            "Charts: revenue, occupancy,",
            "bookings per unit, feedback",
        ],
    )
    add_card(
        s,
        4.7,
        1.35,
        4.0,
        5.3,
        "Core modules",
        [
            "Bookings — statuses, exclusive,",
            "  extensions, expirations",
            "Payments — approve / reject /",
            "  cash / refund / balance",
            "Reports & Analytics — export",
            "Reviews & Feedback — moderate",
            "Staff Role Management — RBAC",
            "AI Chatbot — test & knowledge",
        ],
    )
    add_card(
        s,
        8.9,
        1.35,
        4.0,
        5.3,
        "File Maintenance & Settings",
        [
            "FM lists: Rooms, Cottages,",
            "  Activities, Payments methods,",
            "  Accounts, Gallery, Tour…",
            "",
            "Settings: appearance, resort",
            "  profile, booking rules, hours,",
            "  holds, policies, privacy,",
            "  notifications",
        ],
    )

    # ── 12 Notifications & AI ──
    s = track(new_slide(prs), "Notifications AI")
    add_bg(s)
    add_header_bar(s, "Notifications & AI Chatbot", "Keep people informed and assisted")
    add_card(
        s,
        0.5,
        1.4,
        6.0,
        5.2,
        "System notifications",
        [
            "• Bell on guest + admin layouts",
            "• Types: booking, payment, review, system",
            "• Live pulse every few seconds",
            "• Click opens related screen:",
            "    booking → Bookings (search ref)",
            "    payment → Payment detail",
            "    extension / schedule → focused list",
            "    review → Reviews",
            "• Mark one / mark all read",
            "• Driven by Settings toggles",
            "  (new booking, payment proof, …)",
        ],
    )
    add_card(
        s,
        6.8,
        1.4,
        6.0,
        5.2,
        "AI Chatbot (Gemini)",
        [
            "• Guest floating concierge",
            "• Admin Operations → AI Chatbot",
            "• Chats & testing, history, replies",
            "• Knowledge / persona settings",
            "• Helps with rates, cottages,",
            "  check-in rules, amenities, tour",
            "• Role-aware prompts for",
            "  tourist / staff / admin",
        ],
    )

    # ── 13 Mobile ──
    s = track(new_slide(prs), "Mobile")
    add_bg(s)
    add_header_bar(s, "Flutter Mobile Guest App", "Parity with the guest website")
    add_flow_boxes(
        s,
        [
            ("Sign in", AZURE),
            ("Browse &\nbook", NAVY),
            ("Pay &\nproof", SAND),
            ("My stays", GREEN),
            ("Alerts", RGBColor(0x1E, 0x3A, 0x5F)),
        ],
        top=1.5,
        box_w=2.15,
        box_h=0.95,
        gap=0.3,
        start_x=0.8,
    )
    add_card(
        s,
        0.5,
        2.9,
        6.0,
        3.7,
        "Mobile capabilities",
        [
            "• Accommodations & availability",
            "• Booking + payment draft flow",
            "• Receipt / stay actions",
            "• Modify / extend aligned with web",
            "• Terms acceptance & downloads",
        ],
    )
    add_card(
        s,
        6.8,
        2.9,
        6.0,
        3.7,
        "API bridge",
        [
            "• Auth & profile endpoints",
            "• Booking / payment APIs",
            "• Notification pulse for badge",
            "• Same business rules as web",
            "  (capacity, holds, refunds)",
        ],
    )

    # ── 14 Automation ──
    s = track(new_slide(prs), "Automation")
    add_bg(s)
    add_header_bar(s, "Holds, Expiration & Automation", "Background rules that protect inventory")
    add_vflow(
        s,
        [
            (1, "Guest creates unpaid / pending booking → hold starts"),
            (2, "Reminders fire before deadline (Settings)"),
            (3, "Grace window for late payment webhooks"),
            (4, "If unpaid → expire hold, free room/cottage, notify"),
            (5, "No-show grace after check-in time → staff alert"),
            (6, "Auto check-out when stay window ends (as configured)"),
        ],
        left=0.5,
        width=7.2,
    )
    add_card(
        s,
        8.3,
        1.4,
        4.5,
        5.2,
        "Configured in Settings",
        [
            "• Booking payment deadline",
            "• Extension payment / approval",
            "• Temporary accommodation hold",
            "• Reminder & final reminder",
            "• Expiration grace minutes",
            "• No-show grace",
            "",
            "Keeps the calendar honest",
            "without manual chasing.",
        ],
    )

    # ── 15 E2E summary ──
    s = track(new_slide(prs), "E2E Summary")
    add_bg(s)
    add_header_bar(s, "End-to-End Flow Summary", "One picture of the full system")
    add_flow_boxes(
        s,
        [
            ("Discover", AZURE),
            ("Account", NAVY),
            ("Book", SAND),
            ("Pay", GREEN),
            ("Verify", RGBColor(0x1E, 0x3A, 0x5F)),
            ("Stay", AZURE),
            ("Review", NAVY),
        ],
        top=1.4,
        box_w=1.55,
        box_h=0.85,
        gap=0.22,
        start_x=0.45,
    )
    rows = [
        ("Guest", "Browse → Register/Login → Book → Pay/Proof → Manage stay → Review → Chatbot"),
        ("Desk", "Walk-in Manual Booking → Collect cash/proof → Check-in/out → Handle requests"),
        ("Admin", "Verify pay → Approve exclusive → Reports → FM lists → Settings → Staff RBAC"),
        ("System", "Holds · expirations · notifications · capacity · AI answers"),
    ]
    for i, (who, what) in enumerate(rows):
        y = 2.6 + i * 1.0
        who_box = s.shapes.add_shape(
            MSO_SHAPE.ROUNDED_RECTANGLE, Inches(0.5), Inches(y), Inches(1.8), Inches(0.75)
        )
        who_box.adjustments[0] = 0.15
        who_box.fill.solid()
        who_box.fill.fore_color.rgb = NAVY if i % 2 == 0 else AZURE
        who_box.line.fill.background()
        tf = who_box.text_frame
        tf.paragraphs[0].alignment = PP_ALIGN.CENTER
        run = tf.paragraphs[0].add_run()
        run.text = who
        set_run(run, 14, True, WHITE)
        what_box = s.shapes.add_shape(
            MSO_SHAPE.ROUNDED_RECTANGLE, Inches(2.5), Inches(y), Inches(10.3), Inches(0.75)
        )
        what_box.adjustments[0] = 0.1
        what_box.fill.solid()
        what_box.fill.fore_color.rgb = LIGHT
        what_box.line.color.rgb = LINE
        tf = what_box.text_frame
        tf.word_wrap = True
        run = tf.paragraphs[0].add_run()
        run.text = what
        set_run(run, 13, False, INK)

    # ── 16 Thank you ──
    s = track(new_slide(prs), "End")
    add_bg(s, NAVY)
    add_text(s, 0.7, 2.6, 12, 0.8, "Thank You", 44, True, WHITE, PP_ALIGN.CENTER)
    add_text(
        s,
        0.7,
        3.5,
        12,
        1.0,
        "Talisay Beach Resort Smart Tourism System\nFull system flow for capstone defense / demo",
        16,
        False,
        RGBColor(0xBA, 0xE6, 0xFD),
        PP_ALIGN.CENTER,
    )
    add_text(
        s,
        0.7,
        5.5,
        12,
        0.6,
        "Questions?",
        18,
        True,
        SAND,
        PP_ALIGN.CENTER,
    )

    total = len(slides_meta)
    for i, (slide, _) in enumerate(slides_meta):
        if i == 0 or i == total - 1:
            continue
        add_footer(slide, i + 1, total)

    prs.save(OUT)
    print(f"Saved: {OUT}")


if __name__ == "__main__":
    build()
