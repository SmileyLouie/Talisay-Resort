@extends('layouts.app')

@section('title', ($kind === 'cottage' ? 'Cottage' : 'Room') . ' Management - Talisay Beach Resort')

@push('styles')
    <style>
        .modal-dialog.unit-modal-dialog {
            max-width: 760px;
            max-height: calc(100vh - 2.5rem);
            margin: 1.25rem auto;
        }

        .unit-modal-content {
            max-height: calc(100vh - 2rem);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .unit-modal-form {
            display: flex;
            flex-direction: column;
            min-height: 0;
            flex: 1 1 auto;
            overflow: hidden;
        }

        .unit-modal-form .modal-body {
            overflow-y: auto;
            min-height: 0;
        }

        .amenity-chip {
            border: 1px solid #dbe3ec;
            background: #fff;
            color: #334155;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            padding: 4px 11px;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.15s ease;
        }
        .amenity-chip .amenity-chip-check { display: none; font-size: 12px; }
        .amenity-chip:hover {
            border-color: #1d6fbf;
            background: #e8f2fb;
            color: #155a9c;
        }
        .amenity-chip.is-on {
            background: #0284c7;
            border-color: #0284c7;
            color: #fff;
        }
        .amenity-chip.is-on .amenity-chip-check { display: inline-block; }
        .unit-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11.5px;
            font-weight: 700;
            border: 1px solid transparent;
            cursor: pointer;
            transition: all 0.15s ease;
        }
        .unit-status-pill.is-available { background: #ecfdf5; color: #065f46; border-color: #a7f3d0; }
        .unit-status-pill.is-maintenance { background: #fffbeb; color: #92400e; border-color: #fde68a; }
        .unit-status-pill.is-unavailable { background: #fff1f2; color: #9f1239; border-color: #fecdd3; }
        .amenity-dd { position: relative; width: 100%; }
    .amenity-dd-trigger {
        width: 100%;
        min-height: 40px;
        padding: 8px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #fff;
        color: #0f172a;
        font-size: 13px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        text-align: left;
        cursor: pointer;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    .amenity-dd-trigger:hover { border-color: #94a3b8; }
    .amenity-dd.is-open .amenity-dd-trigger {
        border-color: #0284c7;
        box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.14);
    }
    .amenity-dd-text {
        flex: 1 1 auto;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-weight: 500;
    }
    .amenity-dd-text.is-placeholder { color: #94a3b8; font-weight: 400; }
    .amenity-dd-trigger i {
        color: #64748b;
        font-size: 12px;
        transition: transform .15s ease;
        flex-shrink: 0;
    }
    .amenity-dd.is-open .amenity-dd-trigger i { transform: rotate(180deg); }
    .amenity-dd-menu {
        margin-top: 6px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.12);
        overflow: hidden;
    }
    .amenity-dd-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 12px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        font-size: 11.5px;
        font-weight: 700;
        color: #475569;
    }
    .amenity-dd-head-actions { display: flex; align-items: center; gap: 10px; }
    .amenity-dd-head-actions button {
        border: 0;
        background: transparent;
        padding: 0;
        font-size: 11.5px;
        font-weight: 700;
        color: #0284c7;
        cursor: pointer;
    }
    .amenity-dd-head-actions button:hover { text-decoration: underline; }
    .amenity-dd-list {
        max-height: 190px;
        overflow-y: auto;
        padding: 6px;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }
    .amenity-dd-item {
        display: flex;
        align-items: center;
        gap: 9px;
        padding: 7px 10px;
        border-radius: 8px;
        font-size: 13px;
        color: #1e293b;
        cursor: pointer;
        margin: 0;
        font-weight: 500;
    }
    .amenity-dd-item:hover { background: #f1f5f9; }
    .amenity-dd-item input[type="checkbox"] {
        width: 15px;
        height: 15px;
        accent-color: #0284c7;
        flex-shrink: 0;
        margin: 0;
    }
    .amenity-dd-add {
        display: flex;
        align-items: center;
        gap: 6px;
        padding: 8px 10px;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
    }
    html[data-theme="dark"] .amenity-dd-trigger,
    html[data-theme="dark"] .amenity-dd-menu { background: #1a2029; border-color: #2c3440; color: #e2e8f0; }
    html[data-theme="dark"] .amenity-dd-head,
    html[data-theme="dark"] .amenity-dd-add { background: #141920; border-color: #2c3440; color: #cbd5e1; }
    html[data-theme="dark"] .amenity-dd-item { color: #e2e8f0; }
    html[data-theme="dark"] .amenity-dd-item:hover { background: #232b36; }
    #unitScheduleModal .modal-body {
        padding: 20px 24px 22px !important;
        background: #f8fafc;
    }
    .usched-layout {
        display: grid;
        grid-template-columns: minmax(0, 1.7fr) minmax(310px, 1fr);
        gap: 18px;
        align-items: start;
    }
    @media (max-width: 980px) { .usched-layout { grid-template-columns: 1fr; } }
    .usched-cal-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 16px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .usched-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding-bottom: 12px;
        margin-bottom: 12px;
        border-bottom: 1px solid #f1f5f9;
    }
    .usched-nav { display: inline-flex; align-items: center; gap: 6px; }
    .usched-month-lbl { font-size: 0.96rem; font-weight: 800; color: #0f172a; min-width: 138px; text-align: center; letter-spacing: -0.01em; }
    .usched-legend { display: flex; flex-wrap: wrap; gap: 10px; font-size: 11px; font-weight: 700; color: #475569; }
    .usched-legend span { display: inline-flex; align-items: center; gap: 5px; }
    .usched-dot { width: 8px; height: 8px; border-radius: 999px; display: inline-block; }
    .usched-dot.is-nightly { background: #0284c7; }
    .usched-dot.is-hourly { background: #7c3aed; }
    .usched-dot.is-exclusive { background: #d97706; }
    .usched-dot.is-unavail { background: #dc2626; }
    .usched-grid-head { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; margin-bottom: 6px; }
    .usched-grid-head div { text-align: center; font-size: 10.5px; font-weight: 800; color: #64748b; padding: 3px 0; text-transform: uppercase; letter-spacing: 0.05em; }
    .usched-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .usched-cell {
        min-height: 70px;
        padding: 6px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #ffffff;
        text-align: left;
        display: flex;
        flex-direction: column;
        gap: 4px;
        cursor: pointer;
        outline: none;
        transition: border-color .15s ease, box-shadow .15s ease, background .15s ease;
        overflow: hidden;
    }
    .usched-cell:hover { border-color: #94a3b8; background: #f8fafc; }
    .usched-cell:focus-visible { box-shadow: 0 0 0 2px rgba(2, 132, 199, 0.28); }
    .usched-cell.is-outside { opacity: 0.4; background: #f8fafc; }
    .usched-cell.has-booking { background: #f0f9ff; border-color: #bae6fd; }
    .usched-cell.has-hourly { background: #f5f3ff; border-color: #ddd6fe; }
    .usched-cell.has-exclusive { background: #fffbeb; border-color: #fde68a; }
    .usched-cell.has-unavail { background: #fef2f2; border-color: #fecaca; }
    .usched-cell.is-today { border-color: #94a3b8; }
    .usched-cell.is-selected { border: 2px solid #0284c7 !important; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15); background: #e0f2fe; opacity: 1; }
    .usched-day-num { font-size: 11.5px; font-weight: 800; color: #0f172a; display: flex; align-items: center; justify-content: space-between; line-height: 1.1; }
    .usched-today-tag { font-size: 9px; font-weight: 800; color: #0284c7; background: #e0f2fe; padding: 1px 5px; border-radius: 999px; }
    .usched-pill {
        font-size: 10px;
        line-height: 1.15;
        padding: 3px 5px;
        border-radius: 6px;
        display: flex;
        flex-direction: column;
        gap: 1px;
        overflow: hidden;
        border-left: 2.5px solid transparent;
    }
    .usched-pill strong {
        font-size: 10px;
        font-weight: 800;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        display: block;
    }
    .usched-pill small {
        font-size: 8.5px;
        font-weight: 700;
        opacity: 0.85;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        display: block;
    }
    .usched-pill.is-nightly { background: #e0f2fe; color: #0369a1; border-left-color: #0284c7; }
    .usched-pill.is-hourly { background: #ede9fe; color: #6d28d9; border-left-color: #7c3aed; }
    .usched-pill.is-exclusive { background: #fef3c7; color: #b45309; border-left-color: #d97706; }
    .usched-pill.is-unavail { background: #fee2e2; color: #b91c1c; border-left-color: #dc2626; }
    .usched-detail-card {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        background: #ffffff;
        padding: 16px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        gap: 14px;
    }
    .usched-detail-head {
        padding-bottom: 10px;
        border-bottom: 1px solid #f1f5f9;
    }
    .usched-upcoming-bar {
        display: flex;
        flex-direction: column;
        gap: 6px;
        max-height: 210px;
        overflow-y: auto;
        padding-right: 2px;
    }
    .usched-jump-row {
        width: 100%;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 10px;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #f8fafc;
        color: #0f172a;
        font-size: 12px;
        text-align: left;
        cursor: pointer;
        transition: all .15s ease;
    }
    .usched-jump-row:hover { background: #f0f9ff; border-color: #7dd3fc; }
    .usched-jump-meta { min-width: 0; display: flex; flex-direction: column; gap: 1px; }
    .usched-jump-meta strong { font-size: 12px; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .usched-jump-meta span { font-size: 11px; color: #64748b; font-weight: 600; }
    .usched-booking-item {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 12px 14px;
        font-size: 12.5px;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .usched-badge {
        display: inline-flex;
        align-items: center;
        padding: 2px 8px;
        border-radius: 999px;
        font-size: 10.5px;
        font-weight: 700;
        flex-shrink: 0;
    }
    .usched-badge.is-nightly { background: #e0f2fe; color: #0369a1; }
    .usched-badge.is-hourly { background: #ede9fe; color: #6d28d9; }
    .usched-badge.is-exclusive { background: #fef3c7; color: #b45309; }
    .usched-badge.is-unavail { background: #fee2e2; color: #b91c1c; }
    html[data-theme="dark"] #unitScheduleModal .modal-body { background: #0f141b; }
    html[data-theme="dark"] .usched-cal-card, html[data-theme="dark"] .usched-detail-card { background: #161d26; border-color: #2c3440; }
    html[data-theme="dark"] .usched-cell { background: #1a2029; border-color: #2c3440; }
    html[data-theme="dark"] .usched-day-num, html[data-theme="dark"] .usched-month-lbl, html[data-theme="dark"] .usched-jump-meta strong { color: #e2e8f0; }
    html[data-theme="dark"] .usched-booking-item, html[data-theme="dark"] .usched-jump-row { background: #1a2029; border-color: #2c3440; color: #e2e8f0; }
    #unitStatusModal .modal-dialog { max-width: 600px; }
    #unitStatusModal .modal-body { padding: 1.2rem 1.4rem; display: flex; flex-direction: column; gap: 0.95rem; overflow-x: hidden; }
    #unitStatusModal .manual-row { grid-template-columns: 140px minmax(0, 1fr); gap: 0.85rem; align-items: start; }
    @media (max-width: 576px) { #unitStatusModal .manual-row { grid-template-columns: 1fr; gap: 0.35rem; } }
    #unitStatusModal .manual-row > label { padding-top: 0.45rem; font-size: 12.5px; font-weight: 700; color: #334155; }
    #unitStatusModal .manual-row > div,
    #unitStatusModal select,
    #unitStatusModal input[type="date"],
    #unitStatusModal textarea { width: 100% !important; max-width: 100% !important; min-width: 0; box-sizing: border-box; }
    #unitStatusModal .us-date-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.65rem; }
    @media (max-width: 480px) { #unitStatusModal .us-date-grid { grid-template-columns: 1fr; } }
    #unitStatusModal .us-sub-lbl { display: block; font-size: 11.5px; font-weight: 700; color: #64748b; margin-bottom: 4px; }
    #unitStatusModal #unitStatusReason { min-height: 76px; resize: vertical; }
    #unitStatusModal .us-presets { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 8px; }
    #unitStatusModal .us-presets .amenity-chip { font-size: 11.5px; padding: 4px 10px; }
    #unitStatusModal .us-dp-wrap { position: relative; width: 100%; }
    #unitStatusModal .us-dp-btn {
        width: 100%;
        min-height: 38px;
        padding: 7px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #fff;
        color: #0f172a;
        font-size: 12.5px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        cursor: pointer;
        text-align: left;
        transition: border-color .15s ease, box-shadow .15s ease;
    }
    #unitStatusModal .us-dp-btn:hover { border-color: #94a3b8; }
    #unitStatusModal .us-dp-btn.is-active { border-color: #0284c7; box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.14); }
    #unitStatusModal .us-dp-btn .is-placeholder { color: #94a3b8; }
    #unitStatusModal .us-dp-pop {
        margin-top: 8px;
        padding: 10px;
        border: 1px solid #cbd5e1;
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 12px 26px rgba(15, 23, 42, 0.12);
    }
    #unitStatusModal .us-dp-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        margin-bottom: 8px;
    }
    #unitStatusModal .us-dp-title { font-size: 12.5px; font-weight: 800; color: #0f172a; }
    #unitStatusModal .us-dp-nav {
        width: 26px;
        height: 26px;
        border: 1px solid #e2e8f0;
        border-radius: 7px;
        background: #fff;
        color: #334155;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    #unitStatusModal .us-dp-nav:hover { background: #f1f5f9; }
    #unitStatusModal .us-dp-wk {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 3px;
        margin-bottom: 4px;
        text-align: center;
        font-size: 10px;
        font-weight: 700;
        color: #64748b;
    }
    #unitStatusModal .us-dp-grid {
        display: grid;
        grid-template-columns: repeat(7, 1fr);
        gap: 3px;
    }
    #unitStatusModal .us-dp-day {
        height: 30px;
        border: 1px solid transparent;
        border-radius: 7px;
        background: transparent;
        color: #0f172a;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all .12s ease;
    }
    #unitStatusModal .us-dp-day:hover:not(:disabled) { background: #e0f2fe; color: #0369a1; }
    #unitStatusModal .us-dp-day.is-outside { color: #cbd5e1; }
    #unitStatusModal .us-dp-day.is-today { border-color: #94a3b8; font-weight: 800; }
    #unitStatusModal .us-dp-day.is-selected { background: #0284c7; color: #fff; font-weight: 800; }
    #unitStatusModal .us-dp-day.is-in-range { background: #e0f2fe; color: #0369a1; }
    #unitStatusModal .us-dp-day.is-booked {
        opacity: 0.36;
        filter: blur(0.65px);
        background: #fee2e2;
        color: #991b1b;
        text-decoration: line-through;
        cursor: not-allowed;
    }
    #unitStatusModal .us-dp-day.is-past {
        opacity: 0.32;
        color: #94a3b8;
        cursor: not-allowed;
    }
    #unitStatusModal .us-dp-foot {
        margin-top: 8px;
        padding-top: 6px;
        border-top: 1px solid #f1f5f9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 10.5px;
        color: #64748b;
    }
    html[data-theme="dark"] #unitStatusModal .us-dp-btn,
    html[data-theme="dark"] #unitStatusModal .us-dp-pop { background: #1a2029; border-color: #2c3440; color: #e2e8f0; }
    html[data-theme="dark"] #unitStatusModal .us-dp-day { color: #e2e8f0; }
    html[data-theme="dark"] #unitStatusModal .us-dp-title { color: #e2e8f0; }
    .unit-thumb-btn {
        border: 0;
        padding: 0;
        background: transparent;
        cursor: pointer;
        border-radius: 10px;
        overflow: hidden;
        display: block;
        width: 100%;
        height: 100%;
        position: relative;
    }
    .unit-thumb-btn:hover img { transform: scale(1.06); }
    .unit-thumb-btn img { transition: transform .18s ease; width: 100%; height: 100%; object-fit: cover; display: block; }
    .unit-tour-btn {
        border: 0;
        background: transparent;
        padding: 3px 7px;
        border-radius: 999px;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        transition: background .15s ease;
    }
    .unit-tour-btn:hover { background: #e0f2fe; text-decoration: underline; }
    .unit-file-bar {
        position: relative;
        display: flex;
        align-items: center;
        gap: 10px;
        min-height: 44px;
        padding: 6px 10px;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #ffffff;
        width: 100%;
        box-sizing: border-box;
    }
    .unit-file-bar:focus-within {
        border-color: #0284c7;
        box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.14);
    }
    .unit-file-native {
        position: absolute;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
        overflow: hidden;
    }
    .unit-file-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #f8fafc;
        color: #0f172a;
        font-size: 12.5px;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
        flex-shrink: 0;
        margin: 0 !important;
        transition: background .15s ease, border-color .15s ease;
    }
    .unit-file-btn:hover { background: #e2e8f0; border-color: #94a3b8; }
    .unit-file-list {
        flex: 1 1 auto;
        min-width: 0;
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
    }
    .unit-file-empty {
        font-size: 12.5px;
        color: #64748b;
        font-weight: 500;
    }
    .unit-file-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        max-width: 100%;
        padding: 3px 8px;
        border-radius: 7px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        font-size: 12px;
        color: #0f172a;
    }
    .unit-file-pill.is-new {
        background: #e0f2fe;
        border-color: #bae6fd;
        color: #0369a1;
    }
    .unit-file-name {
        border: 0;
        background: transparent;
        padding: 0;
        font-size: 12px;
        font-weight: 600;
        color: inherit;
        max-width: 210px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        text-align: left;
    }
    button.unit-file-name { cursor: pointer; }
    button.unit-file-name:hover { color: #0284c7; text-decoration: underline; }
    .unit-file-rm {
        border: 0;
        background: transparent;
        padding: 0 2px;
        color: #64748b;
        font-size: 15px;
        line-height: 1;
        font-weight: 700;
        cursor: pointer;
        flex-shrink: 0;
    }
    .unit-file-rm:hover { color: #dc2626; }
    html[data-theme="dark"] .unit-file-bar { background: #1a2029; border-color: #2c3440; }
    html[data-theme="dark"] .unit-file-btn { background: #232b36; border-color: #364152; color: #e2e8f0; }
    html[data-theme="dark"] .unit-file-pill { background: #232b36; border-color: #364152; color: #e2e8f0; }
    .umedia-stage {
        background: #0b1220;
        border-radius: 12px;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        min-height: 320px;
        max-height: 68vh;
        position: relative;
    }
    .umedia-stage video, .umedia-stage img {
        max-width: 100%;
        max-height: 68vh;
        width: auto;
        height: auto;
        display: block;
    }
    .umedia-stage video { width: 100%; }
    .umedia-thumbs {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-top: 12px;
        justify-content: center;
    }
    .umedia-thumbs button {
        width: 58px;
        height: 58px;
        padding: 0;
        border-radius: 8px;
        overflow: hidden;
        border: 2px solid transparent;
        background: #0f172a;
        cursor: pointer;
    }
    .umedia-thumbs button.is-active { border-color: #0284c7; }
    .umedia-thumbs img { width: 100%; height: 100%; object-fit: cover; display: block; }
</style>
@endpush

@section('content')

    @php
        $variant = $variant ?? 'all';
        $listRoute = $kind === 'cottage' ? 'accommodations.cottages' : 'accommodations.index';
        $noun = $kind === 'cottage' ? 'cottages' : 'rooms';
        $Noun = $kind === 'cottage' ? 'Cottage' : 'Room';
        $unitVariants = $unitVariants ?? collect();
        $amenityItems = $amenityItems ?? collect();
        $variantCards = $variantCards ?? collect();
        $variantTabs = collect([
            ['slug' => 'all', 'label' => 'All', 'count' => $stats['total']],
        ])->concat($variantCards);
    @endphp

    <div class="res-head">
        <div>
            <h1>{{ $kind === 'cottage' ? __('Cottages') : __('Rooms') }}</h1>
            <p>{{ $kind === 'cottage' ? __('Rates, guest limits, photos, 360° tours, and whether each cottage can be booked.') : __('Rates, guest limits, photos, 360° tours, and whether each room can be booked.') }}
            </p>
        </div>
        <div class="res-head-actions">
            <button type="button" class="btn-ocean" data-bs-toggle="modal" data-bs-target="#createUnitModal">
                <i class="bi bi-plus-lg"></i>
                <span>{{ $kind === 'cottage' ? __('Add cottage') : __('Add room') }}</span>
            </button>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-semibold text-rose-800"
            role="alert">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="unit-stats unit-stats-variants" data-live-region="unit-stats">
        <div><span>{{ $kind === 'cottage' ? __('Cottages') : __('Rooms') }}</span><strong>{{ $stats['total'] }}</strong>
        </div>
        <div><span>{{ __('Available') }}</span><strong class="is-good">{{ $stats['available'] }}</strong></div>
        <div><span>{{ __('Unavailable') }}</span><strong
                class="{{ $stats['total'] - $stats['available'] > 0 ? 'is-bad' : '' }}">{{ $stats['total'] - $stats['available'] }}</strong>
        </div>
        @foreach($variantCards as $card)
            <div><span>{{ __($card['label']) }}</span><strong>{{ $card['count'] }}</strong></div>
        @endforeach
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div class="res-toolbar">
            @php $currentTab = $variantTabs->firstWhere('slug', $variant) ?? $variantTabs->first(); @endphp
            <div class="dropdown" data-live-region="unit-variant-filter">
                <button type="button" class="manual-kind-btn {{ $variant !== 'all' ? 'is-active' : '' }}"
                    data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('Filter by variant') }}">
                    <span>{{ $currentTab['slug'] === 'all' ? ($kind === 'cottage' ? __('All cottages') : __('All rooms')) : __($currentTab['label']) }}</span>
                    @if($currentTab['count'] !== null)<span
                    class="unit-filter-count">{{ $currentTab['count'] }}</span>@endif
                </button>
                <ul class="dropdown-menu manual-kind-menu unit-filter-menu">
                    @foreach($variantTabs as $tab)
                        <li>
                            <a class="dropdown-item {{ $variant === $tab['slug'] ? 'active' : '' }}"
                                href="{{ $tab['slug'] === 'all' ? route($listRoute) : route($listRoute, ['variant' => $tab['slug']]) }}">
                                <span>{{ $tab['slug'] === 'all' ? ($kind === 'cottage' ? __('All cottages') : __('All rooms')) : __($tab['label']) }}</span>
                                @if($tab['count'] !== null)<span class="unit-filter-count">{{ $tab['count'] }}</span>@endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="res-search unit-search">
                <i class="bi bi-search"></i>
                <input type="search" id="unitSearch" class="form-control-clean"
                    placeholder="{{ $kind === 'cottage' ? __('Find a cottage...') : __('Find a room...') }}"
                    aria-label="{{ $kind === 'cottage' ? __('Find a cottage') : __('Find a room') }}"
                    data-live-pause-if-filled>
            </div>
            <span class="unit-count" id="unitCount" data-total="{{ $units->count() }}"
                data-label="{{ __($kind === 'cottage' ? ':shown of :total cottages' : ':shown of :total rooms', ['shown' => $units->count(), 'total' => $stats['total']]) }}"
                data-live-region="unit-count">{{ __($kind === 'cottage' ? ':shown of :total cottages' : ':shown of :total rooms', ['shown' => $units->count(), 'total' => $stats['total']]) }}</span>
        </div>
        <div class="table-responsive" data-live-region="unit-list">
            <table class="table-clean unit-table">
                <thead>
                    <tr>
                        <th>{{ $kind === 'cottage' ? __('Cottage') : __('Room') }}</th>
                        <th>{{ __('Variant') }}</th>
                        <th>{{ __('Guests') }}</th>
                        <th>{{ $kind === 'cottage' ? __('Per day') : __('Per night') }}</th>
                        @if($kind !== 'cottage')
                            <th>{{ __('Per hour') }}</th>
                        @endif
                        <th>{{ __('360° tour') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th class="text-center"></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($units as $unit)
                        @php
                            $photoUrls = collect(is_array($unit->images) ? $unit->images : [])
                                ->filter()
                                ->map(fn ($p) => str_starts_with((string) $p, 'http') ? (string) $p : '/storage/' . ltrim((string) $p, '/'))
                                ->values()
                                ->all();
                            $photo = $photoUrls[0] ?? null;
                            $photoCount = count($photoUrls);
                            $tourUrl = $unit->tour_video_path
                                ? (str_starts_with((string) $unit->tour_video_path, 'http') ? (string) $unit->tour_video_path : '/storage/' . ltrim((string) $unit->tour_video_path, '/'))
                                : null;
                        @endphp
                        <tr class="unit-row" data-unit-id="{{ $unit->id }}"
                            data-search="{{ strtolower($unit->unit_number . ' ' . $unit->variant_label) }}">
                            <td>
                                <div class="unit-cell">
                                    <div class="unit-thumb">
                                        @if($photo)
                                            <button type="button" class="unit-thumb-btn"
                                                title="{{ __('View photos of') }} {{ $unit->unit_number }}"
                                                onclick="openUnitPhotoPreview({{ Js::from($unit->unit_number) }}, {{ Js::from($photoUrls) }})">
                                                <img src="{{ $photo }}" alt="{{ $unit->unit_number }}" loading="lazy">
                                            </button>
                                        @else
                                            <i class="bi {{ $kind === 'cottage' ? 'bi-house-door' : 'bi-door-closed' }}"></i>
                                        @endif
                                    </div>
                                    <div>
                                        <div class="unit-name">{{ $unit->unit_number }}</div>
                                        <div class="res-note">
                                            {{ $unit->floor_area_sqm ? rtrim(rtrim(number_format($unit->floor_area_sqm, 1), '0'), '.') . ' sqm' : __('No floor area') }}
                                            · {{ $photoCount }} {{ $photoCount === 1 ? __('photo') : __('photos') }}
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="unit-variant">{{ $unit->variant_label ?: '—' }}</span>
                            </td>
                            <td>{{ $unit->partyLabel() }}</td>
                            <td class="res-money"><strong
                                    class="unit-price">₱{{ number_format($unit->price_per_night, 2) }}</strong></td>
                            @if($kind !== 'cottage')
                                <td class="res-money">₱{{ number_format($unit->hourlyRate(), 2) }}</td>
                            @endif
                            <td>
                                @if($tourUrl)
                                    <button type="button" class="unit-tour is-on unit-tour-btn"
                                        title="{{ __('Watch 360° video of') }} {{ $unit->unit_number }}"
                                        onclick="openUnitVideoPreview({{ Js::from($unit->unit_number) }}, {{ Js::from($tourUrl) }})">
                                        {{ __('Video') }}
                                    </button>
                                @else
                                    <span class="unit-tour">{{ __('Not uploaded') }}</span>
                                @endif
                            </td>
                            <td>
                                @php
                                    $uStatus = $unit->effectiveStatus();
                                    $uHasActive = $unit->hasActiveOrUpcomingBookings();
                                    $uHasSched = $unit->hasScheduledUnavailability();
                                    $pillClass = ($uStatus === \App\Models\AccommodationUnit::STATUS_UNDER_MAINTENANCE || ($uHasSched && $unit->status === \App\Models\AccommodationUnit::STATUS_UNDER_MAINTENANCE))
                                        ? 'is-maintenance'
                                        : (($uStatus === \App\Models\AccommodationUnit::STATUS_UNAVAILABLE || $uHasSched) ? 'is-unavailable' : 'is-available');
                                @endphp
                                <button type="button"
                                    class="unit-status-pill {{ $pillClass }}"
                                    onclick="openUnitStatusModal({{ Js::from([
                                        'id' => $unit->id,
                                        'name' => $unit->unit_number,
                                        'status' => $uHasSched ? $unit->status : $uStatus,
                                        'reason' => $unit->status_reason ?? '',
                                        'has_bookings' => $uHasActive,
                                        'unavailable_from' => $unit->unavailable_from?->format('Y-m-d') ?? '',
                                        'unavailable_until' => $unit->unavailableUntilDate()?->format('Y-m-d') ?? '',
                                    ]) }})"
                                    title="{{ __('Change status or schedule/reschedule unavailability') }}">
                                    <i class="bi {{ $pillClass === 'is-available' ? 'bi-check-circle-fill' : ($pillClass === 'is-maintenance' ? 'bi-tools' : 'bi-slash-circle') }}"></i>
                                    <span>{{ $unit->statusLabel() }}</span>
                                </button>
                                @if($uHasSched)
                                    <div class="res-note mt-1 text-rose-700 font-semibold" title="{{ $unit->status_reason }}">
                                        <i class="bi bi-calendar-x me-1"></i>{{ $unit->unavailableDateRangeLabel() }}
                                    </div>
                                @elseif(!$unit->is_available && $unit->status_reason)
                                    <div class="res-note mt-1" title="{{ $unit->status_reason }}">{{ \Illuminate\Support\Str::limit($unit->status_reason, 45) }}</div>
                                @endif
                                @if($uHasActive)
                                    <div class="res-note mt-1 text-sky-700">{{ __('Has active booking') }}</div>
                                @endif
                            </td>
                            <td class="text-center">
                                <button type="button" class="font-medium text-slate-500 hover:text-sky-700 hover:underline bg-transparent border-0 p-0" style="font-size:11px;white-space:nowrap;cursor:pointer;"
                                    title="Booking calendar & schedule for {{ $unit->unit_number }}"
                                    onclick="openUnitScheduleModal({{ $unit->id }}, {{ Js::from($unit->unit_number) }})">
                                    {{ __('View calendar') }}
                                </button>
                            </td>
                            <td class="text-end">
                                <div class="unit-actions">
                                    <button type="button" class="res-icon-btn" title="Edit {{ $unit->unit_number }}"
                                        aria-label="Edit {{ $unit->unit_number }}"
                                        onclick="openEditModal({{ json_encode($unit) }})">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button" class="res-icon-btn unit-delete"
                                        title="Delete {{ $unit->unit_number }}"
                                        aria-label="Delete {{ $unit->unit_number }}"
                                        onclick="openDeleteUnitModal({{ Js::from([
                                            'id' => $unit->id,
                                            'name' => $unit->unit_number,
                                            'has_bookings' => $uHasActive,
                                        ]) }})">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $kind === 'cottage' ? 8 : 9 }}" class="text-center py-12 text-slate-400">
                                <p class="text-sm mb-0">{{ $kind === 'cottage' ? __('No cottages yet.') : __('No rooms yet.') }}
                                </p>
                            </td>
                        </tr>
                    @endforelse
                    @if($units->isNotEmpty())
                        <tr id="unitNoMatch" hidden>
                            <td colspan="{{ $kind === 'cottage' ? 8 : 9 }}" class="text-center py-10 text-slate-400">
                                <p class="text-sm mb-0">
                                    {{ $kind === 'cottage' ? __('No cottages match that search.') : __('No rooms match that search.') }}
                                </p>
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>

    {{-- ── Create Unit Modal ────────────────────────────────────────────────── --}}
    <div class="modal fade" id="createUnitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
            <div class="modal-content manual-modal unit-modal-content">
                <form action="{{ route('accommodations.store') }}" method="POST" enctype="multipart/form-data"
                    class="unit-modal-form">
                    @csrf
                    <div class="manual-head">
                        <div>
                            <h5>Add {{ strtolower($Noun) }}</h5>
                            <p>Set the name, rates, guest limit, photos, and an optional 360° tour.</p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>

                    <div class="modal-body unit-modal-body">
                        @if($errors->any() && !old('_method'))
                            <div class="unit-modal-error" role="alert">
                                {{ $errors->first() }}
                            </div>
                        @endif
                        @include('accommodations.partials.unit-fields', ['prefix' => 'create', 'mode' => 'create'])
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ocean">Add {{ strtolower($Noun) }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ── Edit Unit Modal ──────────────────────────────────────────────────── --}}
    <div class="modal fade" id="editUnitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered unit-modal-dialog">
            <div class="modal-content manual-modal unit-modal-content">
                <div class="manual-head">
                    <div>
                        <h5 id="editModalTitle">Edit {{ strtolower($Noun) }}</h5>
                        <p>Update the rates, guest limit, amenities, or media.</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>

                <form id="editUnitForm"
                    action="{{ old('editing_unit_id') ? '/accommodations/' . old('editing_unit_id') : '' }}" method="POST"
                    enctype="multipart/form-data" class="unit-modal-form">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="editing_unit_id" id="editUnitId" value="{{ old('editing_unit_id') }}">
                    <div class="modal-body unit-modal-body">
                        @include('accommodations.partials.unit-fields', ['prefix' => 'edit', 'mode' => 'edit'])
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn-ocean">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- ── Unit Status & Reason Modal ──────────────────────────────────────── --}}
    <div class="modal fade" id="unitStatusModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content manual-modal">
                <form id="unitStatusForm" method="POST" action="">
                    @csrf
                    <div class="manual-head">
                        <div>
                            <h5 id="unitStatusModalTitle">{{ __('Update Room / Cottage Status') }}</h5>
                            <p>{{ __('Set availability or maintenance status. Guests will see the reason when unavailable.') }}</p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="modal-body space-y-3">
                        <div id="unitStatusBookingWarn" class="hidden rounded-xl border border-amber-300 bg-amber-50 p-3 text-xs font-semibold text-amber-900">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            {{ __('This unit has active or upcoming bookings. You cannot block all dates indefinitely — choose "Schedule for specific dates" below to block open dates instead.') }}
                        </div>
                        <div class="manual-row">
                            <label for="unitStatusSelect">{{ __('Status') }} <span class="req-star">*</span></label>
                            <select name="status" id="unitStatusSelect" class="form-select-clean text-xs" required>
                                <option value="available">{{ __('Available (Bookable)') }}</option>
                                <option value="under_maintenance">{{ __('Under Maintenance') }}</option>
                                <option value="unavailable">{{ __('Unavailable') }}</option>
                            </select>
                        </div>
                        <div id="unitStatusReasonWrap" class="space-y-3">
                            <div class="manual-row manual-row-top">
                                <label>{{ __('Schedule') }}</label>
                                <div class="space-y-2 w-full">
                                    <select name="unavailable_mode" id="unitUnavailableMode" class="form-select-clean text-xs">
                                        <option value="scheduled">{{ __('Schedule / Reschedule for specific dates') }}</option>
                                        <option value="immediate">{{ __('Immediately (all dates until set back to Available)') }}</option>
                                    </select>
                                    <div id="unitUnavailableDatesWrap" class="us-dp-wrap">
                                        <input type="hidden" name="unavailable_from" id="unitUnavailableFrom" value="">
                                        <input type="hidden" name="unavailable_until" id="unitUnavailableUntil" value="">
                                        <div class="us-date-grid">
                                            <div>
                                                <span class="us-sub-lbl">{{ __('From date') }}</span>
                                                <button type="button" id="usDpFromBtn" class="us-dp-btn" aria-label="{{ __('Unavailable from') }}">
                                                    <span id="usDpFromText" class="is-placeholder">mm/dd/yyyy</span>
                                                    <i class="bi bi-calendar3 text-slate-400"></i>
                                                </button>
                                            </div>
                                            <div>
                                                <span class="us-sub-lbl">{{ __('Until date') }}</span>
                                                <button type="button" id="usDpUntilBtn" class="us-dp-btn" aria-label="{{ __('Unavailable until') }}">
                                                    <span id="usDpUntilText" class="is-placeholder">mm/dd/yyyy</span>
                                                    <i class="bi bi-calendar3 text-slate-400"></i>
                                                </button>
                                            </div>
                                        </div>
                                        <div id="usDpPop" class="us-dp-pop" hidden>
                                            <div class="us-dp-head">
                                                <button type="button" class="us-dp-nav" id="usDpPrev" aria-label="{{ __('Previous month') }}"><i class="bi bi-chevron-left"></i></button>
                                                <span class="us-dp-title" id="usDpMonthTitle"></span>
                                                <button type="button" class="us-dp-nav" id="usDpNext" aria-label="{{ __('Next month') }}"><i class="bi bi-chevron-right"></i></button>
                                            </div>
                                            <div class="us-dp-wk">
                                                <div>Su</div><div>Mo</div><div>Tu</div><div>We</div><div>Th</div><div>Fr</div><div>Sa</div>
                                            </div>
                                            <div class="us-dp-grid" id="usDpGrid"></div>
                                            <div class="us-dp-foot">
                                                <span><span style="display:inline-block;width:8px;height:8px;border-radius:999px;background:#fca5a5;margin-right:4px;"></span>{{ __('Blurred dates are already booked') }}</span>
                                                <button type="button" id="usDpClear" class="bg-transparent border-0 p-0 text-sky-700 font-bold" style="font-size:11px;cursor:pointer;">{{ __('Clear') }}</button>
                                            </div>
                                        </div>
                                    </div>
                                    <span class="manual-hint m-0" id="unitScheduleModeHint">{{ __('Only the selected dates are blocked; guests can still book other open dates.') }}</span>
                                </div>
                            </div>
                            <div class="manual-row manual-row-top">
                                <label for="unitStatusReason">{{ __('Reason (shown to guests)') }} <span class="req-star">*</span></label>
                                <div>
                                    <textarea name="status_reason" id="unitStatusReason" rows="3" maxlength="500" class="form-control-clean text-xs" placeholder="{{ __('Explain why this room/cottage is under maintenance or unavailable') }}"></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="manual-foot" style="justify-content:space-between;">
                        <button type="button" id="unitStatusOpenCalendarBtn" class="btn-secondary-clean text-xs" style="width:auto;">
                            <i class="bi bi-calendar3 me-1"></i>{{ __('View Calendar') }}
                        </button>
                        <div class="flex items-center gap-2">
                            <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="submit" id="unitStatusSubmitBtn" class="btn-ocean">{{ __('Save status') }}</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if(auth()->user()?->isAdmin())
    {{-- ── Quick Add Variant Card Modal ────────────────────────────────────── --}}
    <div class="modal fade" id="quickAddVariantModal" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
            <div class="modal-content manual-modal">
                <form id="quickAddVariantForm" method="POST" action="{{ route('maintenance.store', 'variants') }}">
                    @csrf
                    <input type="hidden" name="is_active" value="1">
                    <input type="hidden" name="applies_to" value="{{ $kind }}">
                    <div class="manual-head">
                        <div>
                            <h5>{{ $kind === 'cottage' ? __('Add cottage variant') : __('Add room variant') }}</h5>
                            <p>{{ $kind === 'cottage' ? __('Create a new cottage variant and select it right away.') : __('Create a new room variant and select it right away.') }}</p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="modal-body space-y-3">
                        <div id="quickVariantError" class="unit-modal-error" role="alert" hidden></div>
                        <div class="manual-row">
                            <label for="quickVariantLabel">{{ __('Label') }} <span class="req-star">*</span></label>
                            <input type="text" id="quickVariantLabel" name="label" class="form-control-clean text-xs" minlength="2" maxlength="80" required placeholder="{{ __('Variant name') }}" aria-label="{{ __('Variant name') }}">
                        </div>
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" id="quickVariantSaveBtn" class="btn-ocean">{{ __('Save variant') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
    @if(auth()->user()?->isAdmin())
    {{-- ── Quick Add Amenity Card Modal ────────────────────────────────────── --}}
    <div class="modal fade" id="quickAddAmenityModal" tabindex="-1" aria-hidden="true" style="z-index: 1065;">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
            <div class="modal-content manual-modal">
                <form id="quickAddAmenityForm" method="POST" action="{{ route('maintenance.store', 'amenities') }}">
                    @csrf
                    <input type="hidden" name="is_active" value="1">
                    <input type="hidden" name="applies_to" value="{{ $kind }}">
                    <div class="manual-head">
                        <div>
                            <h5>{{ $kind === 'cottage' ? __('Add cottage amenity') : __('Add room amenity') }}</h5>
                            <p>{{ $kind === 'cottage' ? __('Create a new cottage amenity and select it right away.') : __('Create a new room amenity and select it right away.') }}</p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="modal-body space-y-3">
                        <div id="quickAmenityError" class="unit-modal-error" role="alert" hidden></div>
                        <div class="manual-row">
                            <label for="quickAmenityName">{{ __('Amenity') }} <span class="req-star">*</span></label>
                            <input type="text" id="quickAmenityName" name="name" class="form-control-clean text-xs" minlength="2" maxlength="80" required placeholder="{{ __('Amenity name') }}" aria-label="{{ __('Amenity name') }}">
                        </div>
                    </div>
                    <div class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" id="quickAmenitySaveBtn" class="btn-ocean">{{ __('Save amenity') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
    {{-- ── Unit Booking & Availability Calendar Modal ─────────────────────── --}}
    <div class="modal fade" id="unitScheduleModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered unit-modal-dialog" style="max-width: 1120px;">
            <div class="modal-content manual-modal unit-modal-content">
                <div class="manual-head">
                    <div>
                        <h5 id="unitScheduleTitle">{{ __('Booking & Availability Calendar') }}</h5>
                        <p id="unitScheduleSubtitle">{{ __('Click any date to see who booked it, booking type, or schedule unavailability.') }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" id="unitScheduleEditStatusBtn" class="btn-secondary-clean text-xs" style="width:auto;">
                            <i class="bi bi-sliders me-1"></i>{{ __('Set / Reschedule Status') }}
                        </button>
                        <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>
                <div class="modal-body unit-modal-body">
                    <div id="unitScheduleLoading" class="text-center py-8 text-sm text-slate-500">
                        <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                        {{ __('Loading booking calendar...') }}
                    </div>
                    <div id="unitScheduleContent" class="usched-layout" hidden>
                        <div class="usched-cal-card">
                            <div class="usched-toolbar">
                                <div class="usched-nav">
                                    <button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" id="uschedPrevBtn" style="width:auto;" aria-label="{{ __('Previous month') }}"><i class="bi bi-chevron-left"></i></button>
                                    <span class="usched-month-lbl" id="uschedMonthLabel"></span>
                                    <button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" id="uschedNextBtn" style="width:auto;" aria-label="{{ __('Next month') }}"><i class="bi bi-chevron-right"></i></button>
                                    <button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" id="uschedTodayBtn" style="width:auto;">{{ __('Today') }}</button>
                                </div>
                                <div class="usched-legend">
                                    <span><i class="usched-dot is-nightly"></i>{{ __('Nightly') }}</span>
                                    <span><i class="usched-dot is-hourly"></i>{{ __('Hourly') }}</span>
                                    <span><i class="usched-dot is-exclusive"></i>{{ __('Exclusive') }}</span>
                                    <span><i class="usched-dot is-unavail"></i>{{ __('Unavailable') }}</span>
                                </div>
                            </div>
                            <div class="usched-grid-head">
                                <div>Sun</div><div>Mon</div><div>Tue</div><div>Wed</div><div>Thu</div><div>Fri</div><div>Sat</div>
                            </div>
                            <div class="usched-grid" id="uschedCalendarGrid"></div>
                        </div>
                        <div class="usched-detail-card">
                            <div class="usched-detail-head">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ __('Selected Date') }}</div>
                                <h6 class="text-base font-extrabold text-slate-900 mb-0 mt-0.5" id="uschedSelectedDateTitle">—</h6>
                            </div>
                            <div id="uschedSelectedBody" class="space-y-2.5"></div>
                            <div id="uschedUpcomingWrap" hidden>
                                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">{{ __('Upcoming Reservations') }}</div>
                                <div class="usched-upcoming-bar" id="uschedUpcomingList"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>
    {{-- ── Unit 360° Video & Photo Preview Modal ───────────────────────────── --}}
    <div class="modal fade" id="unitMediaPreviewModal" tabindex="-1" aria-hidden="true" style="z-index: 1070;">
        <div class="modal-dialog modal-lg modal-dialog-centered" style="max-width: 820px;">
            <div class="modal-content manual-modal">
                <div class="manual-head">
                    <div>
                        <h5 id="unitMediaPreviewTitle">{{ __('Media Preview') }}</h5>
                        <p id="unitMediaPreviewSub">{{ __('Preview uploaded photo or 360° video.') }}</p>
                    </div>
                    <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <div class="modal-body" style="padding: 18px 20px;">
                    <div class="umedia-stage" id="unitMediaStage"></div>
                    <div class="umedia-thumbs" id="unitMediaThumbs" hidden></div>
                </div>
                <div class="manual-foot">
                    <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Close') }}</button>
                </div>
            </div>
        </div>
    </div>
    {{-- ── Delete Unit Modal (with Required Reason) ────────────────────────── --}}
    <div class="modal fade" id="deleteUnitModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content manual-modal">
                <form id="deleteUnitForm" method="POST" action="">
                    @csrf
                    @method('DELETE')
                    <div class="manual-head">
                        <div>
                            <h5 id="deleteUnitModalTitle">{{ __('Delete Room / Cottage') }}</h5>
                            <p id="deleteUnitModalSub">{{ __('Provide a reason for removing this unit from the resort inventory.') }}</p>
                        </div>
                        <button type="button" class="manual-close" data-bs-dismiss="modal" aria-label="Close">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <div class="modal-body space-y-3">
                        <div id="deleteUnitBookingWarn" class="hidden rounded-xl border border-rose-300 bg-rose-50 p-3.5 text-xs font-semibold text-rose-900 leading-relaxed">
                            <i class="bi bi-info-circle-fill me-1.5"></i>
                            <span id="deleteUnitBookingWarnText">{{ __('This room/cottage cannot be deleted because it currently has an active or upcoming booking on a scheduled date.') }}</span>
                        </div>
                        <div id="deleteUnitReasonWrap" class="manual-row manual-row-top">
                            <label for="deleteUnitReason">{{ __('Reason for deletion') }} <span class="req-star">*</span></label>
                            <textarea name="deleted_reason" id="deleteUnitReason" rows="2" minlength="3" maxlength="500" required class="form-control-clean text-xs" placeholder="{{ __('Reason for deletion') }}"></textarea>
                        </div>
                    </div>
                    <div id="deleteUnitFooter" class="manual-foot">
                        <button type="button" class="btn-secondary-clean" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                        <button type="submit" id="deleteUnitSubmitBtn" class="btn-ocean" style="background:#dc2626;border-color:#dc2626;">{{ __('Delete unit') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            @if($errors->any() && !old('_method'))
                const createModal = document.getElementById('createUnitModal');
                if (createModal && window.bootstrap) {
                    bootstrap.Modal.getOrCreateInstance(createModal).show();
                }
            @endif
    });
        function autoCalcHourlyRate(nightInput, hourlyId) {
            const hourlyField = document.getElementById(hourlyId);
            if (!hourlyField) return;
            const prefix = hourlyId.replace(/Hourly$/, '');
            const autoCb = document.getElementById(prefix + 'AutoHourly');
            if (autoCb && !autoCb.checked) return;
            const nightly = parseFloat(nightInput.value);
            if (!isNaN(nightly) && nightly > 0) {
                hourlyField.value = (Math.round((nightly / 12) * 100) / 100).toFixed(2);
            } else {
                hourlyField.value = '';
            }
            hourlyField.dispatchEvent(new Event('input', { bubbles: true }));
        }

        function toggleHourlyAutoMode(checkbox, priceId, hourlyId) {
            const priceField = document.getElementById(priceId);
            const hourlyField = document.getElementById(hourlyId);
            if (!hourlyField) return;
            if (checkbox.checked && priceField) {
                autoCalcHourlyRate(priceField, hourlyId);
            } else {
                hourlyField.focus();
            }
        }
        function syncExtraGuestRulePreview(prefix) {
            const preview = document.getElementById(prefix + 'ExtraGuestPreview');
            if (!preview) return;
            const extra = Math.max(0, parseInt(document.getElementById(prefix + 'ExtraGuests')?.value || '0', 10) || 0);
            const rawAge = String(document.getElementById(prefix + 'ExtraMaxAge')?.value ?? '').trim();
            const fee = Math.max(0, parseFloat(document.getElementById(prefix + 'ExtraFee')?.value || '0') || 0);
            if (extra <= 0) {
                preview.innerHTML = 'Leave extra = 0 for no add-on. Example: <strong>+2 extra</strong>, <strong>≤ 3 yrs old</strong>, <strong>₱0</strong> allows 2 extra kids aged 3 &amp; below for free.';
                return;
            }
            const feeText = fee > 0 ? ('₱' + fee.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' / extra') : 'Free';
            if (rawAge !== '' && !Number.isNaN(Number(rawAge))) {
                const maxAge = Math.max(0, Math.min(17, parseInt(rawAge, 10) || 0));
                const noun = extra === 1 ? 'kid' : 'kids';
                const ageText = maxAge === 0 ? 'under 1 yr old' : ('age ' + maxAge + ' & below');
                preview.innerHTML = '<span class="text-sky-700 font-semibold"><i class="bi bi-check-circle-fill me-1"></i>Rule preview:</span> Allows <strong>+' + extra + ' extra ' + noun + '</strong> (' + ageText + ' · ' + feeText + '). Adults cannot use kid-only extra slots.';
            } else {
                const noun = extra === 1 ? 'guest' : 'guests';
                preview.innerHTML = '<span class="text-sky-700 font-semibold"><i class="bi bi-check-circle-fill me-1"></i>Rule preview:</span> Allows <strong>+' + extra + ' extra ' + noun + '</strong> (any age · ' + feeText + ').';
            }
        }
function openEditModal(unit) {
            document.getElementById('editModalTitle').textContent = 'Edit ' + unit.unit_number;
            document.getElementById('editUnitForm').action = '/accommodations/' + unit.id;
            const editIdEl = document.getElementById('editUnitId');
            if (editIdEl) editIdEl.value = unit.id;
            const numberInput = document.getElementById('editUnitNo');
            const ownNumber = String(unit.unit_number || '').match(/(\d+)\s*$/);
            numberInput.dataset.ignore = unit.id;
            numberInput.value = ownNumber ? Number(ownNumber[1]) : '';
            checkUnitNumber(numberInput);
            const form = document.getElementById('editUnitForm');
            const variantSelect = form.querySelector('select[name="variant"]');
            if (variantSelect) {
                const opts = Array.from(variantSelect.options).filter(o => !o.disabled && o.value !== '');
                const match = opts.find(o => o.value === unit.variant) || opts[0];
                variantSelect.value = match ? match.value : '';
            }
            document.getElementById('editPrice').value = unit.price_per_night;
            const hourlyField = document.getElementById('editHourly');
            if (hourlyField) {
                const storedHourly = unit.price_per_hour;
                hourlyField.value = storedHourly === null || storedHourly === ''
                    ? (Math.round(Number(unit.price_per_night) / 12 * 100) / 100).toFixed(2)
                    : storedHourly;
            }
            const guestsField = document.getElementById('editGuests');
            if (guestsField) {
                guestsField.value = unit.max_occupancy || unit.max_adults || 1;
            } else {
                document.getElementById('editAdults').value = unit.max_adults || unit.max_occupancy;
                document.getElementById('editChildren').value = unit.max_children || 0;
                const extraGuestsEl = document.getElementById('editExtraGuests');
                const extraMaxAgeEl = document.getElementById('editExtraMaxAge');
                const extraFeeEl = document.getElementById('editExtraFee');
                if (extraGuestsEl) extraGuestsEl.value = unit.extra_guests_allowed ?? 0;
                if (extraMaxAgeEl) extraMaxAgeEl.value = (unit.extra_guest_max_age !== null && unit.extra_guest_max_age !== undefined) ? unit.extra_guest_max_age : '';
                if (extraFeeEl) extraFeeEl.value = Number(unit.extra_guest_fee || 0) > 0 ? Number(unit.extra_guest_fee).toFixed(2) : 0;
                syncExtraGuestRulePreview('edit');
            }
            document.getElementById('editFloorArea').value = unit.floor_area_sqm || '';
            document.getElementById('editDescription').value = unit.description || '';

            const amenities = document.getElementById('editAmenities');
            amenities.value = Array.isArray(unit.amenities) ? unit.amenities.join('\n') : '';
            syncAmenityChips(amenities);

            form.querySelectorAll('input[type="file"]').forEach(input => { input.value = ''; });
            window.__editUnitMedia = {
                unitName: unit.unit_number || 'Unit',
                existingVideo: unit.tour_video_path || null,
                existingPhotos: Array.isArray(unit.images) ? unit.images.filter(Boolean).slice() : [],
                removedPhotos: [],
            };
            const rmVideoInput = document.getElementById('editRemoveTourVideo');
            if (rmVideoInput) rmVideoInput.value = '0';
            if (typeof syncEditMediaFileBars === 'function') syncEditMediaFileBars();

            bootstrap.Modal.getOrCreateInstance(document.getElementById('editUnitModal')).show();
        }
        function amenityLines(box) {
            return box.value.split('\n').map((line) => line.trim()).filter(Boolean);
        }
        function ensureAmenityCheckbox(listHost, name, box) {
            if (!listHost || !name) return;
            const exists = Array.from(listHost.querySelectorAll('.js-amenity-check'))
                .some((cb) => cb.value.toLowerCase() === name.toLowerCase());
            if (exists) return;
            const lbl = document.createElement('label');
            lbl.className = 'amenity-dd-item';
            const cb = document.createElement('input');
            cb.type = 'checkbox';
            cb.className = 'js-amenity-check';
            cb.value = name;
            const span = document.createElement('span');
            span.textContent = name;
            lbl.appendChild(cb);
            lbl.appendChild(span);
            cb.addEventListener('change', () => syncAmenitiesFromChecks(box));
            listHost.appendChild(lbl);
        }
        function syncAmenitiesFromChecks(box) {
            const wrap = box.closest('.unit-amenities');
            if (!wrap) return;
            const picked = Array.from(wrap.querySelectorAll('.js-amenity-check:checked')).map((cb) => cb.value);
            box.value = picked.join('\n');
            updateAmenityTriggerLabel(wrap, picked);
            box.dispatchEvent(new Event('input', { bubbles: true }));
        }
        function updateAmenityTriggerLabel(wrap, picked) {
            const txt = wrap.querySelector('.js-amenity-dd-text');
            if (!txt) return;
            if (!picked.length) {
                txt.textContent = 'Select amenities';
                txt.classList.add('is-placeholder');
            } else if (picked.length <= 2) {
                txt.textContent = picked.join(', ');
                txt.classList.remove('is-placeholder');
            } else {
                txt.textContent = `${picked.slice(0, 2).join(', ')} +${picked.length - 2} more`;
                txt.classList.remove('is-placeholder');
            }
        }
        function syncAmenityChips(box) {
            const wrap = box.closest('.unit-amenities');
            if (!wrap) return;
            const listHost = wrap.querySelector('.js-amenity-list');
            const lines = amenityLines(box);
            lines.forEach((line) => ensureAmenityCheckbox(listHost, line, box));
            const lower = lines.map((line) => line.toLowerCase());
            wrap.querySelectorAll('.js-amenity-check').forEach((cb) => {
                cb.checked = lower.includes(cb.value.toLowerCase());
            });
            updateAmenityTriggerLabel(wrap, lines);
        }
        document.querySelectorAll('.unit-amenities').forEach((wrap) => {
            const box = wrap.querySelector('.js-amenities');
            const dd = wrap.querySelector('.js-amenity-dd');
            const trigger = wrap.querySelector('.js-amenity-dd-trigger');
            const menu = wrap.querySelector('.js-amenity-dd-menu');
            const listHost = wrap.querySelector('.js-amenity-list');
            const customInput = wrap.querySelector('.js-amenity-custom-input');
            const addBtn = wrap.querySelector('.js-amenity-add-btn');
            const allBtn = wrap.querySelector('.js-amenity-all');
            const clearBtn = wrap.querySelector('.js-amenity-clear');

            trigger?.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                const opening = menu.hidden;
                document.querySelectorAll('.js-amenity-dd').forEach((other) => {
                    if (other !== dd) {
                        other.classList.remove('is-open');
                        const m = other.querySelector('.js-amenity-dd-menu');
                        const t = other.querySelector('.js-amenity-dd-trigger');
                        if (m) m.hidden = true;
                        if (t) t.setAttribute('aria-expanded', 'false');
                    }
                });
                menu.hidden = !opening;
                dd.classList.toggle('is-open', opening);
                trigger.setAttribute('aria-expanded', opening ? 'true' : 'false');
            });

            wrap.querySelectorAll('.js-amenity-check').forEach((cb) => {
                cb.addEventListener('change', () => syncAmenitiesFromChecks(box));
            });

            const addCustomAmenity = () => {
                if (!customInput) return;
                const val = customInput.value.trim().replace(/\s+/g, ' ');
                if (val.length < 2) { customInput.focus(); return; }
                ensureAmenityCheckbox(listHost, val, box);
                const lines = amenityLines(box);
                if (!lines.some((l) => l.toLowerCase() === val.toLowerCase())) {
                    lines.push(val);
                    box.value = lines.join('\n');
                }
                customInput.value = '';
                syncAmenityChips(box);
                box.dispatchEvent(new Event('input', { bubbles: true }));
            };

            addBtn?.addEventListener('click', addCustomAmenity);
            customInput?.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') { e.preventDefault(); addCustomAmenity(); }
            });
            allBtn?.addEventListener('click', () => {
                wrap.querySelectorAll('.js-amenity-check').forEach((cb) => { cb.checked = true; });
                syncAmenitiesFromChecks(box);
            });
            clearBtn?.addEventListener('click', () => {
                wrap.querySelectorAll('.js-amenity-check').forEach((cb) => { cb.checked = false; });
                syncAmenitiesFromChecks(box);
            });

            syncAmenityChips(box);
        });
        document.addEventListener('click', (e) => {
            if (e.target.closest('.js-amenity-dd')) return;
            document.querySelectorAll('.js-amenity-dd.is-open').forEach((dd) => {
                dd.classList.remove('is-open');
                const m = dd.querySelector('.js-amenity-dd-menu');
                const t = dd.querySelector('.js-amenity-dd-trigger');
                if (m) m.hidden = true;
                if (t) t.setAttribute('aria-expanded', 'false');
            });
        });

        let currentStatusUnit = null;

        function syncUnitStatusModalFields() {
            const sel = document.getElementById('unitStatusSelect');
            const wrap = document.getElementById('unitStatusReasonWrap');
            const modeSel = document.getElementById('unitUnavailableMode');
            const datesWrap = document.getElementById('unitUnavailableDatesWrap');
            const fromEl = document.getElementById('unitUnavailableFrom');
            const untilEl = document.getElementById('unitUnavailableUntil');
            const hintEl = document.getElementById('unitScheduleModeHint');
            const reason = document.getElementById('unitStatusReason');
            const submitBtn = document.getElementById('unitStatusSubmitBtn');
            const warn = document.getElementById('unitStatusBookingWarn');
            if (!sel || !wrap || !reason) return;

            const isAvail = sel.value === 'available';
            const hasBookings = sel.dataset.hasBookings === '1';
            const isScheduled = !isAvail && modeSel?.value === 'scheduled';
            const blockedImmediate = !isAvail && !isScheduled && hasBookings;

            wrap.hidden = isAvail;
            reason.required = !isAvail;
            if (datesWrap) datesWrap.style.display = isScheduled ? 'block' : 'none';
            if (!isScheduled) {
                const pop = document.getElementById('usDpPop');
                if (pop) pop.hidden = true;
            }
            if (hintEl) {
                hintEl.textContent = isScheduled
                    ? 'Only the selected dates are blocked; booked dates are blurred and cannot be selected.'
                    : 'Blocks the entire unit on all dates until you set it back to Available.';
            }
            if (warn) warn.classList.toggle('hidden', !blockedImmediate);
            if (submitBtn) submitBtn.disabled = blockedImmediate;
        }

        // ── Custom Blurred-Date Picker for Status Schedule ──
        const usDpState = {
            bookedMap: {}, // iso -> "Guest (Kind)"
            activePart: 'from',
            year: new Date().getFullYear(),
            month: new Date().getMonth(),
        };
        const usPad2 = (n) => String(n).padStart(2, '0');
        const usIso = (y, m, d) => `${y}-${usPad2(m + 1)}-${usPad2(d)}`;
        const usPretty = (iso) => {
            const p = String(iso || '').split('-');
            return p.length === 3 ? `${p[1]}/${p[2]}/${p[0]}` : 'mm/dd/yyyy';
        };
        function usSyncDateButtons() {
            const fromVal = document.getElementById('unitUnavailableFrom')?.value || '';
            const untilVal = document.getElementById('unitUnavailableUntil')?.value || '';
            const fTxt = document.getElementById('usDpFromText');
            const uTxt = document.getElementById('usDpUntilText');
            if (fTxt) {
                fTxt.textContent = fromVal ? usPretty(fromVal) : 'mm/dd/yyyy';
                fTxt.classList.toggle('is-placeholder', !fromVal);
            }
            if (uTxt) {
                uTxt.textContent = untilVal ? usPretty(untilVal) : 'mm/dd/yyyy';
                uTxt.classList.toggle('is-placeholder', !untilVal);
            }
            const popOpen = !document.getElementById('usDpPop')?.hidden;
            document.getElementById('usDpFromBtn')?.classList.toggle('is-active', popOpen && usDpState.activePart === 'from');
            document.getElementById('usDpUntilBtn')?.classList.toggle('is-active', popOpen && usDpState.activePart === 'until');
        }
        function usRangeCrossesBooking(startIso, endIso) {
            if (!startIso || !endIso || endIso < startIso) return false;
            const d = new Date(startIso + 'T00:00:00');
            const end = new Date(endIso + 'T00:00:00');
            while (d <= end) {
                const iso = usIso(d.getFullYear(), d.getMonth(), d.getDate());
                if (usDpState.bookedMap[iso]) return true;
                d.setDate(d.getDate() + 1);
            }
            return false;
        }
        function usRenderPicker() {
            const titleEl = document.getElementById('usDpMonthTitle');
            const gridEl = document.getElementById('usDpGrid');
            if (!titleEl || !gridEl) return;
            const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
            titleEl.textContent = `${months[usDpState.month]} ${usDpState.year}`;

            const now = new Date();
            const todayIso = usIso(now.getFullYear(), now.getMonth(), now.getDate());
            const fromVal = document.getElementById('unitUnavailableFrom')?.value || '';
            const untilVal = document.getElementById('unitUnavailableUntil')?.value || '';

            const firstDay = new Date(usDpState.year, usDpState.month, 1).getDay();
            const daysInMonth = new Date(usDpState.year, usDpState.month + 1, 0).getDate();
            const prevDays = new Date(usDpState.year, usDpState.month, 0).getDate();
            const totalCells = Math.ceil((firstDay + daysInMonth) / 7) * 7;

            let html = '';
            for (let i = 0; i < totalCells; i++) {
                let y = usDpState.year, m = usDpState.month, d = 1, outside = false;
                if (i < firstDay) {
                    outside = true; m = usDpState.month - 1; if (m < 0) { m = 11; y--; }
                    d = prevDays - (firstDay - 1 - i);
                } else if (i >= firstDay + daysInMonth) {
                    outside = true; m = usDpState.month + 1; if (m > 11) { m = 0; y++; }
                    d = i - (firstDay + daysInMonth) + 1;
                } else {
                    d = i - firstDay + 1;
                }
                const iso = usIso(y, m, d);
                const bookedInfo = usDpState.bookedMap[iso] || '';
                const isPast = iso < todayIso;
                const crosses = usDpState.activePart === 'until' && fromVal && iso >= fromVal && usRangeCrossesBooking(fromVal, iso);
                const beforeFrom = usDpState.activePart === 'until' && fromVal && iso < fromVal;
                const disabled = !!bookedInfo || isPast || crosses || beforeFrom;
                const isSel = iso === fromVal || iso === untilVal;
                const inRange = fromVal && untilVal && iso > fromVal && iso < untilVal;
                const cls = [
                    'us-dp-day',
                    outside ? 'is-outside' : '',
                    iso === todayIso ? 'is-today' : '',
                    bookedInfo ? 'is-booked' : (disabled ? 'is-past' : ''),
                    isSel ? 'is-selected' : (inRange ? 'is-in-range' : ''),
                ].filter(Boolean).join(' ');
                const tip = bookedInfo ? `Booked by ${bookedInfo}` : (crosses ? 'Range crosses a booked date' : '');
                html += `<button type="button" class="${cls}" data-iso="${iso}" ${disabled ? 'disabled' : ''} ${tip ? `title="${tip.replace(/"/g, '&quot;')}"` : ''}>${d}</button>`;
            }
            gridEl.innerHTML = html;
            gridEl.querySelectorAll('.us-dp-day:not(:disabled)').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const picked = btn.dataset.iso;
                    const fEl = document.getElementById('unitUnavailableFrom');
                    const uEl = document.getElementById('unitUnavailableUntil');
                    if (usDpState.activePart === 'from') {
                        if (fEl) fEl.value = picked;
                        if (uEl && (!uEl.value || uEl.value < picked || usRangeCrossesBooking(picked, uEl.value))) {
                            uEl.value = picked;
                        }
                        usDpState.activePart = 'until';
                    } else {
                        if (uEl) uEl.value = picked;
                        const pop = document.getElementById('usDpPop');
                        if (pop) pop.hidden = true;
                    }
                    usSyncDateButtons();
                    usRenderPicker();
                });
            });
        }
        async function usLoadUnitBookedDates(unitId) {
            usDpState.bookedMap = {};
            try {
                const res = await fetch('/accommodations/' + encodeURIComponent(unitId) + '/schedule', {
                    headers: { 'Accept': 'application/json' },
                    cache: 'no-store',
                });
                const data = await res.json();
                (data?.bookings || []).forEach((b) => {
                    const lbl = `${b.guest_name || 'Guest'} (${b.kind || 'Booking'})`;
                    (b.dates || []).forEach((iso) => {
                        usDpState.bookedMap[iso] = lbl;
                    });
                });
            } catch (e) {}
            usRenderPicker();
        }

        function openUnitStatusModal(unit) {
            currentStatusUnit = unit;
            const form = document.getElementById('unitStatusForm');
            const title = document.getElementById('unitStatusModalTitle');
            const sel = document.getElementById('unitStatusSelect');
            const modeSel = document.getElementById('unitUnavailableMode');
            const fromEl = document.getElementById('unitUnavailableFrom');
            const untilEl = document.getElementById('unitUnavailableUntil');
            const reason = document.getElementById('unitStatusReason');
            const pop = document.getElementById('usDpPop');
            if (!form || !sel || !reason) return;
            form.action = '/accommodations/' + encodeURIComponent(unit.id) + '/toggle-availability';
            if (title) title.textContent = 'Status for ' + unit.name;
            sel.value = unit.status || 'available';
            sel.dataset.hasBookings = unit.has_bookings ? '1' : '0';
            const hasDates = !!(unit.unavailable_from);
            if (modeSel) {
                modeSel.value = (hasDates || unit.has_bookings || unit.force_scheduled) ? 'scheduled' : 'immediate';
            }
            if (fromEl) fromEl.value = unit.unavailable_from || '';
            if (untilEl) untilEl.value = unit.unavailable_until || unit.unavailable_from || '';
            reason.value = unit.reason || '';
            if (pop) pop.hidden = true;
            const initDate = (fromEl?.value || '').split('-').map(Number);
            if (initDate.length === 3 && initDate[0] > 2000) {
                usDpState.year = initDate[0];
                usDpState.month = initDate[1] - 1;
            } else {
                const now = new Date();
                usDpState.year = now.getFullYear();
                usDpState.month = now.getMonth();
            }
            usSyncDateButtons();
            syncUnitStatusModalFields();
            usLoadUnitBookedDates(unit.id);
            bootstrap.Modal.getOrCreateInstance(document.getElementById('unitStatusModal')).show();
        }

        document.getElementById('usDpFromBtn')?.addEventListener('click', () => {
            const pop = document.getElementById('usDpPop');
            const toggleOff = !pop.hidden && usDpState.activePart === 'from';
            usDpState.activePart = 'from';
            pop.hidden = toggleOff;
            usSyncDateButtons();
            if (!toggleOff) usRenderPicker();
        });
        document.getElementById('usDpUntilBtn')?.addEventListener('click', () => {
            const pop = document.getElementById('usDpPop');
            const toggleOff = !pop.hidden && usDpState.activePart === 'until';
            usDpState.activePart = 'until';
            pop.hidden = toggleOff;
            usSyncDateButtons();
            if (!toggleOff) usRenderPicker();
        });
        document.getElementById('usDpPrev')?.addEventListener('click', () => {
            usDpState.month--;
            if (usDpState.month < 0) { usDpState.month = 11; usDpState.year--; }
            usRenderPicker();
        });
        document.getElementById('usDpNext')?.addEventListener('click', () => {
            usDpState.month++;
            if (usDpState.month > 11) { usDpState.month = 0; usDpState.year++; }
            usRenderPicker();
        });
        document.getElementById('usDpClear')?.addEventListener('click', () => {
            const fEl = document.getElementById('unitUnavailableFrom');
            const uEl = document.getElementById('unitUnavailableUntil');
            if (fEl) fEl.value = '';
            if (uEl) uEl.value = '';
            usDpState.activePart = 'from';
            usSyncDateButtons();
            usRenderPicker();
        });
        document.getElementById('unitStatusForm')?.addEventListener('submit', function (e) {
            const sel = document.getElementById('unitStatusSelect');
            const modeSel = document.getElementById('unitUnavailableMode');
            const fEl = document.getElementById('unitUnavailableFrom');
            if (sel && sel.value !== 'available' && modeSel?.value === 'scheduled' && !fEl?.value) {
                e.preventDefault();
                const pop = document.getElementById('usDpPop');
                usDpState.activePart = 'from';
                if (pop) pop.hidden = false;
                usSyncDateButtons();
                usRenderPicker();
            }
        });

        document.getElementById('unitStatusSelect')?.addEventListener('change', syncUnitStatusModalFields);
        document.getElementById('unitUnavailableMode')?.addEventListener('change', syncUnitStatusModalFields);
        document.getElementById('unitStatusOpenCalendarBtn')?.addEventListener('click', function () {
            if (!currentStatusUnit) return;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('unitStatusModal')).hide();
            openUnitScheduleModal(currentStatusUnit.id, currentStatusUnit.name);
        });

        // ── Interactive Unit Schedule & Reservation Calendar ──
        (function () {
            const modalEl = document.getElementById('unitScheduleModal');
            const titleEl = document.getElementById('unitScheduleTitle');
            const subEl = document.getElementById('unitScheduleSubtitle');
            const loadingEl = document.getElementById('unitScheduleLoading');
            const contentEl = document.getElementById('unitScheduleContent');
            const monthLabel = document.getElementById('uschedMonthLabel');
            const gridEl = document.getElementById('uschedCalendarGrid');
            const selTitle = document.getElementById('uschedSelectedDateTitle');
            const selBody = document.getElementById('uschedSelectedBody');
            const editStatusBtn = document.getElementById('unitScheduleEditStatusBtn');

            let schedData = null;
            let viewYear = new Date().getFullYear();
            let viewMonth = new Date().getMonth();
            let selectedIso = '';

            const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
            const pad2 = (n) => String(n).padStart(2, '0');
            const toIso = (y, m, d) => `${y}-${pad2(m + 1)}-${pad2(d)}`;
            const prettyIso = (iso) => {
                const p = String(iso || '').split('-');
                return p.length === 3 ? `${p[1]}/${p[2]}/${p[0]}` : iso;
            };
            const weekdayOf = (iso) => {
                const d = new Date(iso + 'T00:00:00');
                return isNaN(d.getTime()) ? '' : d.toLocaleDateString('en-US', { weekday: 'long' });
            };
            const kindClass = (k) => k === 'Hourly' ? 'is-hourly' : (k === 'Exclusive' ? 'is-exclusive' : 'is-nightly');
            const shortGuest = (name) => String(name || 'Guest').trim().split(/\s+/)[0].slice(0, 12);

            function bookingsForDate(iso) {
                if (!schedData || !Array.isArray(schedData.bookings)) return [];
                return schedData.bookings.filter((b) => Array.isArray(b.dates) && b.dates.includes(iso));
            }

            function isUnavailOn(iso) {
                const blk = schedData?.unavailable_block;
                if (!blk || !Array.isArray(blk.dates)) return false;
                return blk.dates.includes(iso);
            }

            function renderSelectedDate(iso) {
                selectedIso = iso;
                if (selTitle) selTitle.textContent = `${prettyIso(iso)} · ${weekdayOf(iso)}`;
                if (!selBody) return;

                const dayBookings = bookingsForDate(iso);
                const unavail = isUnavailOn(iso) ? schedData.unavailable_block : null;
                let html = '';

                if (unavail) {
                    html += `
                        <div class="usched-booking-item" style="border-color:#fecaca;background:#fef2f2;">
                            <div class="flex items-center justify-between gap-2">
                                <span class="usched-badge is-unavail"><i class="bi bi-slash-circle me-1"></i>${esc(unavail.status_label)}</span>
                                <span class="text-[11px] font-bold text-rose-700">${esc(unavail.from_display)} – ${esc(unavail.until_display)}</span>
                            </div>
                            <div class="text-xs text-rose-900 mt-1">${esc(unavail.reason || 'Scheduled unavailable by management.')}</div>
                            <div class="mt-2">
                                <button type="button" class="btn-secondary-clean text-xs py-1 px-2.5" style="width:auto;" onclick="openRescheduleFromCalendar()">
                                    <i class="bi bi-calendar-event me-1"></i>Reschedule / Edit Status
                                </button>
                            </div>
                        </div>
                    `;
                }

                if (dayBookings.length > 0) {
                    dayBookings.forEach((b) => {
                        const stayTxt = b.kind === 'Hourly'
                            ? `${esc(b.check_in_display)} · ${esc(b.time_slot || (b.hours + ' hr'))}`
                            : `${esc(b.check_in_display)} → ${esc(b.check_out_display)} (${b.nights} ${b.nights === 1 ? 'night' : 'nights'})`;
                        html += `
                            <div class="usched-booking-item">
                                <div class="flex items-center justify-between gap-2">
                                    <strong class="text-slate-900">${esc(b.reference_no)}</strong>
                                    <span class="usched-badge ${kindClass(b.kind)}">${esc(b.kind)}</span>
                                </div>
                                <div><span class="text-slate-500">Booked by:</span> <strong>${esc(b.guest_name)}</strong></div>
                                ${b.guest_contact ? `<div><span class="text-slate-500">Contact:</span> ${esc(b.guest_contact)}</div>` : ''}
                                <div><span class="text-slate-500">Stay:</span> ${stayTxt}</div>
                                <div class="flex items-center justify-between text-xs pt-1 border-t border-slate-100 mt-1">
                                    <span>${b.guests_count} ${b.guests_count === 1 ? 'guest' : 'guests'} · <strong>₱${esc(b.total_amount)}</strong></span>
                                    <span class="font-bold text-sky-700">${esc(b.stage_label)}</span>
                                </div>
                                <div class="mt-1.5">
                                    <a href="/bookings?search=${encodeURIComponent(b.reference_no)}" class="btn-secondary-clean text-xs py-1 px-2.5 no-underline" style="width:auto;">
                                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Booking
                                    </a>
                                </div>
                            </div>
                        `;
                    });
                } else if (!unavail) {
                    html += `
                        <div class="usched-booking-item">
                            <div class="text-emerald-700 font-bold"><i class="bi bi-check-circle-fill me-1"></i>Available on ${prettyIso(iso)}</div>
                            <div class="text-xs text-slate-500">No reservations on this date. You can schedule unavailability or maintenance on this date.</div>
                            <div class="mt-2">
                                <button type="button" class="btn-ocean text-xs py-1.5 px-3" style="width:auto;" onclick="openRescheduleFromCalendar('${esc(iso)}')">
                                    <i class="bi bi-calendar-x me-1"></i>Schedule Unavailability
                                </button>
                            </div>
                        </div>
                    `;
                }

                selBody.innerHTML = html;
                gridEl?.querySelectorAll('.usched-cell').forEach((cell) => {
                    cell.classList.toggle('is-selected', cell.dataset.iso === iso);
                });
            }

            function renderCalendar() {
                if (!gridEl || !monthLabel) return;
                const monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
                monthLabel.textContent = `${monthNames[viewMonth]} ${viewYear}`;

                const firstDay = new Date(viewYear, viewMonth, 1).getDay();
                const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
                const prevDays = new Date(viewYear, viewMonth, 0).getDate();
                const now = new Date();
                const todayIso = toIso(now.getFullYear(), now.getMonth(), now.getDate());

                let cells = '';
                const totalCells = Math.ceil((firstDay + daysInMonth) / 7) * 7;
                for (let idx = 0; idx < totalCells; idx++) {
                    let y = viewYear, m = viewMonth, d = 1, outside = false;
                    if (idx < firstDay) {
                        outside = true;
                        m = viewMonth - 1;
                        if (m < 0) { m = 11; y--; }
                        d = prevDays - (firstDay - 1 - idx);
                    } else if (idx >= firstDay + daysInMonth) {
                        outside = true;
                        m = viewMonth + 1;
                        if (m > 11) { m = 0; y++; }
                        d = idx - (firstDay + daysInMonth) + 1;
                    } else {
                        d = idx - firstDay + 1;
                    }
                    const iso = toIso(y, m, d);
                    const bks = bookingsForDate(iso);
                    const unav = isUnavailOn(iso);
                    const firstKind = bks[0]?.kind || '';
                    const tintCls = unav
                        ? 'has-unavail'
                        : (firstKind === 'Hourly' ? 'has-hourly' : (firstKind === 'Exclusive' ? 'has-exclusive' : (firstKind ? 'has-booking' : '')));
                    const cls = [
                        'usched-cell',
                        outside ? 'is-outside' : '',
                        tintCls,
                        iso === todayIso ? 'is-today' : '',
                        iso === selectedIso ? 'is-selected' : '',
                    ].filter(Boolean).join(' ');

                    let pills = '';
                    if (unav) {
                        const lbl = schedData?.unavailable_block?.status === 'under_maintenance' ? 'Maintenance' : 'Unavailable';
                        pills += `<span class="usched-pill is-unavail"><strong>${lbl}</strong><small>Blocked</small></span>`;
                    }
                    bks.slice(0, 2).forEach((b) => {
                        pills += `<span class="usched-pill ${kindClass(b.kind)}" title="${esc(b.guest_name)} · ${esc(b.kind)}"><strong>${esc(shortGuest(b.guest_name))}</strong><small>${esc(b.kind)}</small></span>`;
                    });
                    if (bks.length > 2) {
                        pills += `<span class="usched-pill is-nightly"><strong>+${bks.length - 2} more</strong></span>`;
                    }

                    cells += `<button type="button" class="${cls}" data-iso="${iso}">
                        <span class="usched-day-num"><span>${d}</span>${iso === todayIso ? '<span class="usched-today-tag">Today</span>' : ''}</span>
                        ${pills}
                    </button>`;
                }
                gridEl.innerHTML = cells;
                gridEl.querySelectorAll('.usched-cell').forEach((cell) => {
                    cell.addEventListener('click', () => renderSelectedDate(cell.dataset.iso));
                });
            }

            window.openRescheduleFromCalendar = function (prefillIso) {
                if (!schedData || !schedData.unit) return;
                const u = schedData.unit;
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                openUnitStatusModal({
                    id: u.id,
                    name: u.unit_number,
                    status: prefillIso ? 'unavailable' : (u.raw_status !== 'available' ? u.raw_status : 'unavailable'),
                    reason: u.status_reason || '',
                    has_bookings: !!u.has_bookings,
                    unavailable_from: prefillIso || u.unavailable_from || '',
                    unavailable_until: prefillIso || u.unavailable_until || u.unavailable_from || '',
                    force_scheduled: true,
                });
            };

            window.openUnitScheduleModal = async function (unitId, unitName) {
                if (!modalEl) return;
                if (titleEl) titleEl.textContent = (unitName || 'Unit') + ' · Booking & Availability Calendar';
                if (subEl) subEl.textContent = 'Click any date to view booked guest details, booking type, or schedule/reschedule unavailability.';
                if (loadingEl) loadingEl.hidden = false;
                if (contentEl) contentEl.hidden = true;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();

                try {
                    const res = await fetch('/accommodations/' + encodeURIComponent(unitId) + '/schedule', {
                        headers: { 'Accept': 'application/json' },
                        cache: 'no-store',
                    });
                    schedData = await res.json();
                    const now = new Date();
                    const todayIso = toIso(now.getFullYear(), now.getMonth(), now.getDate());
                    viewYear = now.getFullYear();
                    viewMonth = now.getMonth();
                    selectedIso = todayIso;

                    const upWrap = document.getElementById('uschedUpcomingWrap');
                    const upList = document.getElementById('uschedUpcomingList');
                    if (upWrap && upList) {
                        const allBks = Array.isArray(schedData?.bookings) ? schedData.bookings : [];
                        const upcomingBks = allBks.filter((b) => (b.check_out || b.check_in) >= todayIso);
                        const listBks = upcomingBks.length > 0 ? upcomingBks : allBks;
                        if (listBks.length > 0) {
                            upWrap.hidden = false;
                            upList.innerHTML = listBks.slice(0, 8).map((b) =>
                                `<button type="button" class="usched-jump-row" data-jump-iso="${esc(b.check_in)}">
                                    <span class="usched-jump-meta">
                                        <strong>${esc(b.guest_name)}</strong>
                                        <span>${esc(b.check_in_display)}${b.kind !== 'Hourly' && b.check_out_display !== b.check_in_display ? ' → ' + esc(b.check_out_display) : ''}</span>
                                    </span>
                                    <span class="usched-badge ${kindClass(b.kind)}">${esc(b.kind)}</span>
                                </button>`
                            ).join('');
                            upList.querySelectorAll('.usched-jump-row').forEach((btn) => {
                                btn.addEventListener('click', () => {
                                    const iso = btn.dataset.jumpIso;
                                    if (!iso) return;
                                    const parts = iso.split('-').map(Number);
                                    if (parts.length === 3) {
                                        viewYear = parts[0];
                                        viewMonth = parts[1] - 1;
                                        selectedIso = iso;
                                        renderCalendar();
                                        renderSelectedDate(iso);
                                    }
                                });
                            });
                        } else {
                            upWrap.hidden = true;
                            upList.innerHTML = '';
                        }
                    }
                    if (loadingEl) loadingEl.hidden = true;
                    if (contentEl) contentEl.hidden = false;
                    renderCalendar();
                    renderSelectedDate(selectedIso);
                } catch (err) {
                    if (loadingEl) loadingEl.textContent = 'Could not load schedule. Please try again.';
                }
            };

            document.getElementById('uschedPrevBtn')?.addEventListener('click', () => {
                viewMonth--;
                if (viewMonth < 0) { viewMonth = 11; viewYear--; }
                renderCalendar();
            });
            document.getElementById('uschedNextBtn')?.addEventListener('click', () => {
                viewMonth++;
                if (viewMonth > 11) { viewMonth = 0; viewYear++; }
                renderCalendar();
            });
            document.getElementById('uschedTodayBtn')?.addEventListener('click', () => {
                const now = new Date();
                viewYear = now.getFullYear();
                viewMonth = now.getMonth();
                renderCalendar();
                renderSelectedDate(toIso(viewYear, viewMonth, now.getDate()));
            });
            editStatusBtn?.addEventListener('click', () => openRescheduleFromCalendar());
        })();
        document.querySelectorAll('.js-preset-reason').forEach((btn) => {
            btn.addEventListener('click', () => {
                const reason = document.getElementById('unitStatusReason');
                if (reason) { reason.value = btn.dataset.reason || ''; reason.focus(); }
            });
        });

        function openDeleteUnitModal(unit) {
            const form = document.getElementById('deleteUnitForm');
            const title = document.getElementById('deleteUnitModalTitle');
            const sub = document.getElementById('deleteUnitModalSub');
            const reason = document.getElementById('deleteUnitReason');
            const reasonWrap = document.getElementById('deleteUnitReasonWrap');
            const footer = document.getElementById('deleteUnitFooter');
            const warn = document.getElementById('deleteUnitBookingWarn');
            const warnText = document.getElementById('deleteUnitBookingWarnText');
            const submitBtn = document.getElementById('deleteUnitSubmitBtn');
            if (!form) return;
            form.action = '/accommodations/' + encodeURIComponent(unit.id);
            const blocked = !!unit.has_bookings;
            if (title) title.textContent = blocked ? ('Cannot Delete ' + unit.name) : ('Delete ' + unit.name);
            if (sub) sub.classList.toggle('hidden', blocked);
            if (warn) warn.classList.toggle('hidden', !blocked);
            if (warnText && blocked) {
                warnText.textContent = unit.name + ' cannot be deleted because it currently has an active booking on a scheduled date. Complete or cancel all active bookings first.';
            }
            if (reasonWrap) reasonWrap.classList.toggle('hidden', blocked);
            if (footer) footer.classList.toggle('hidden', blocked);
            if (reason) {
                reason.value = '';
                reason.disabled = blocked;
            }
            if (submitBtn) submitBtn.disabled = blocked;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteUnitModal')).show();
        }
        function checkUnitNumber(input) {
            const p = input.id.replace(/UnitNo$/, '');
            const wrap = document.getElementById(p + 'UnitNoWrap');
            const hint = document.getElementById(p + 'UnitNoHint');
            const hidden = document.getElementById(p + 'UnitNumber');
            const prefix = input.dataset.prefix;
            const ignore = Number(input.dataset.ignore || 0);
            const taken = JSON.parse(input.dataset.units || '[]')
                .filter(unit => unit.id !== ignore)
                .map(unit => unit.number);
            let next = 1;
            while (taken.includes(next)) next++;

            const n = Number(input.value);
            const valid = input.value !== '' && Number.isInteger(n) && n > 0;
            const isTaken = valid && taken.includes(n);
            hidden.value = valid ? `${prefix} ${n}` : '';
            wrap.classList.toggle('is-taken', isTaken);
            hint.classList.toggle('is-taken', isTaken);
            input.setCustomValidity(isTaken ? `${prefix} ${n} is already taken. Use ${prefix} ${next}.` : '');
            input.dataset.next = next;
            if (isTaken) {
                hint.innerHTML = `${prefix} ${n} is already taken. <button type="button">Use ${prefix} ${next}</button>`;
            } else {
                hint.textContent = valid ? `Saved as ${prefix} ${n}.` : `Enter a unit number (next available: ${next}).`;
            }
        }
        document.querySelectorAll('.js-unit-no').forEach((input) => {
            const hint = document.getElementById(input.id.replace(/UnitNo$/, '') + 'UnitNoHint');
            hint.addEventListener('click', (event) => {
                if (!event.target.closest('button')) return;
                input.value = input.dataset.next;
                checkUnitNumber(input);
                input.focus();
            });
            input.addEventListener('input', () => checkUnitNumber(input));
            checkUnitNumber(input);
        });
        (function () {
            const search = document.getElementById('unitSearch');
            if (!search) return;
            search.addEventListener('input', () => {
                const count = document.getElementById('unitCount');
                const noMatch = document.getElementById('unitNoMatch');
                const term = search.value.trim().toLowerCase();
                let shown = 0;
                document.querySelectorAll('.unit-row').forEach(row => {
                    const match = !term || row.dataset.search.includes(term);
                    row.hidden = !match;
                    if (match) shown++;
                });
                if (noMatch) noMatch.hidden = !term || shown > 0;
                if (count) count.textContent = term ? `${shown} of ${count.dataset.total} shown` : count.dataset.label;
            });
        })();
        (function () {
            const unitId = new URLSearchParams(window.location.search).get('unit');
            const row = unitId && document.querySelector('.unit-row[data-unit-id="' + CSS.escape(unitId) + '"]');
            if (!row) return;
            row.classList.add('unit-row-focus');
            row.scrollIntoView({ block: 'center', behavior: 'smooth' });
        })();
        (function () {
            const modalEl = document.getElementById('quickAddVariantModal');
            const form = document.getElementById('quickAddVariantForm');
            const labelInput = document.getElementById('quickVariantLabel');
            const appliesSelect = document.getElementById('quickVariantApplies');
            const errBox = document.getElementById('quickVariantError');
            const saveBtn = document.getElementById('quickVariantSaveBtn');
            let targetSelectId = null;

            window.openQuickAddVariantModal = function (selectId) {
                targetSelectId = selectId || null;
                if (!modalEl || !form) return;
                if (labelInput) {
                    labelInput.value = '';
                    labelInput.classList.remove('av-bad');
                    const avMsg = labelInput.parentElement?.querySelector('.av-msg');
                    if (avMsg) avMsg.remove();
                }
                if (errBox) {
                    errBox.textContent = '';
                    errBox.hidden = true;
                }
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save variant';
                }
                const inst = bootstrap.Modal.getOrCreateInstance(modalEl);
                inst.show();
                setTimeout(() => {
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    if (backdrops.length > 1) {
                        backdrops[backdrops.length - 1].style.zIndex = '1060';
                    }
                    labelInput?.focus();
                }, 150);
            };

            if (modalEl) {
                modalEl.addEventListener('hidden.bs.modal', function () {
                    if (document.querySelector('.modal.show')) {
                        document.body.classList.add('modal-open');
                    }
                });
            }

            form?.addEventListener('submit', async function (e) {
                e.preventDefault();
                if (!form.reportValidity()) return;
                if (errBox) {
                    errBox.textContent = '';
                    errBox.hidden = true;
                }
                if (saveBtn) {
                    saveBtn.disabled = true;
                    saveBtn.textContent = 'Saving...';
                }
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: new FormData(form),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.record) {
                        const firstErr = data.errors
                            ? Object.values(data.errors).flat()[0]
                            : (data.message || 'Could not save variant. Please check the name and try again.');
                        if (errBox) {
                            errBox.textContent = firstErr;
                            errBox.hidden = false;
                        }
                        if (saveBtn) {
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Save variant';
                        }
                        return;
                    }
                    const rec = data.record;
                    const pageKind = @json($kind);
                    const fitsPage = rec.applies_to === 'both' || rec.applies_to === pageKind;
                    if (fitsPage) {
                        document.querySelectorAll('.js-unit-variant-select').forEach((sel) => {
                            if (sel.options.length === 1 && sel.options[0].value === '') {
                                sel.innerHTML = '<option value="" disabled>All variants</option>';
                                sel.required = true;
                            }
                            let existing = Array.from(sel.options).find((o) => o.value === rec.slug);
                            if (!existing) {
                                existing = document.createElement('option');
                                existing.value = rec.slug;
                                existing.textContent = rec.label;
                                sel.appendChild(existing);
                            } else {
                                existing.textContent = rec.label;
                            }
                        });
                        if (targetSelectId) {
                            const target = document.getElementById(targetSelectId);
                            if (target) target.value = rec.slug;
                        }
                    }
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                } catch (err) {
                    if (errBox) {
                        errBox.textContent = 'Network error while saving variant.';
                        errBox.hidden = false;
                    }
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save variant';
                    }
                }
            });
        })();
        (function () {
            const modalEl = document.getElementById('quickAddAmenityModal');
            const form = document.getElementById('quickAddAmenityForm');
            const nameInput = document.getElementById('quickAmenityName');
            const errBox = document.getElementById('quickAmenityError');
            const saveBtn = document.getElementById('quickAmenitySaveBtn');
            let targetTextareaId = null;

            window.openQuickAddAmenityModal = function (textareaId) {
                targetTextareaId = textareaId || null;
                if (!modalEl || !form) return;
                if (nameInput) {
                    nameInput.value = '';
                    nameInput.classList.remove('av-bad');
                    const avMsg = nameInput.parentElement?.querySelector('.av-msg');
                    if (avMsg) avMsg.remove();
                }
                if (errBox) {
                    errBox.textContent = '';
                    errBox.hidden = true;
                }
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save amenity';
                }
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                setTimeout(() => {
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    if (backdrops.length > 1) {
                        backdrops[backdrops.length - 1].style.zIndex = '1060';
                    }
                    nameInput?.focus();
                }, 150);
            };

            if (modalEl) {
                modalEl.addEventListener('hidden.bs.modal', function () {
                    if (document.querySelector('.modal.show')) {
                        document.body.classList.add('modal-open');
                    }
                });
            }

            form?.addEventListener('submit', async function (e) {
                e.preventDefault();
                if (!form.reportValidity()) return;
                if (errBox) {
                    errBox.textContent = '';
                    errBox.hidden = true;
                }
                if (saveBtn) {
                    saveBtn.disabled = true;
                    saveBtn.textContent = 'Saving...';
                }
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: new FormData(form),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.record) {
                        const firstErr = data.errors
                            ? Object.values(data.errors).flat()[0]
                            : (data.message || 'Could not save amenity. Please check the name and try again.');
                        if (errBox) {
                            errBox.textContent = firstErr;
                            errBox.hidden = false;
                        }
                        if (saveBtn) {
                            saveBtn.disabled = false;
                            saveBtn.textContent = 'Save amenity';
                        }
                        return;
                    }
                    const recName = String(data.record.name || '').trim();
                    if (recName) {
                        document.querySelectorAll('.unit-amenities').forEach((wrap) => {
                            const listHost = wrap.querySelector('.js-amenity-list');
                            const box = wrap.querySelector('.js-amenities');
                            if (listHost && box) ensureAmenityCheckbox(listHost, recName, box);
                        });
                        if (targetTextareaId) {
                            const targetBox = document.getElementById(targetTextareaId);
                            if (targetBox) {
                                const lines = amenityLines(targetBox);
                                if (!lines.some((l) => l.toLowerCase() === recName.toLowerCase())) {
                                    lines.push(recName);
                                    targetBox.value = lines.join('\n');
                                }
                                syncAmenityChips(targetBox);
                                targetBox.dispatchEvent(new Event('input', { bubbles: true }));
                            }
                        }
                    }
                    bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                } catch (err) {
                    if (errBox) {
                        errBox.textContent = 'Network error while saving amenity.';
                        errBox.hidden = false;
                    }
                    if (saveBtn) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save amenity';
                    }
                }
            });
        })();
        (function () {
            const modalEl = document.getElementById('unitMediaPreviewModal');
            const titleEl = document.getElementById('unitMediaPreviewTitle');
            const subEl = document.getElementById('unitMediaPreviewSub');
            const stageEl = document.getElementById('unitMediaStage');
            const thumbsEl = document.getElementById('unitMediaThumbs');

            function showPreviewModal() {
                if (!modalEl) return;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
                setTimeout(() => {
                    const backdrops = document.querySelectorAll('.modal-backdrop');
                    if (backdrops.length > 1) {
                        backdrops[backdrops.length - 1].style.zIndex = '1065';
                    }
                }, 60);
            }

            if (modalEl) {
                modalEl.addEventListener('hidden.bs.modal', function () {
                    const vid = stageEl?.querySelector('video');
                    if (vid) {
                        vid.pause();
                        vid.removeAttribute('src');
                        vid.load();
                    }
                    if (stageEl) stageEl.innerHTML = '';
                    if (thumbsEl) { thumbsEl.innerHTML = ''; thumbsEl.hidden = true; }
                    if (document.querySelector('.modal.show')) {
                        document.body.classList.add('modal-open');
                    }
                });
            }

            window.openUnitVideoPreview = function (unitName, videoUrl) {
                if (!stageEl || !videoUrl) return;
                if (titleEl) titleEl.textContent = (unitName || 'Unit') + ' · 360° Tour Video';
                if (subEl) subEl.textContent = 'Uploaded 360° video preview.';
                stageEl.innerHTML = '';
                const video = document.createElement('video');
                video.src = videoUrl;
                video.controls = true;
                video.playsInline = true;
                video.autoplay = true;
                stageEl.appendChild(video);
                if (thumbsEl) { thumbsEl.innerHTML = ''; thumbsEl.hidden = true; }
                showPreviewModal();
            };

            window.openUnitPhotoPreview = function (unitName, urls, startIndex) {
                const list = Array.isArray(urls) ? urls.filter(Boolean) : [];
                if (!stageEl || !list.length) return;
                let activeIdx = Math.max(0, Math.min(list.length - 1, Number(startIndex || 0)));
                if (titleEl) titleEl.textContent = (unitName || 'Unit') + ' · Photos';

                function paint(idx) {
                    activeIdx = idx;
                    if (subEl) subEl.textContent = `Photo ${idx + 1} of ${list.length}`;
                    stageEl.innerHTML = '';
                    const img = document.createElement('img');
                    img.src = list[idx];
                    img.alt = (unitName || 'Unit') + ' photo ' + (idx + 1);
                    stageEl.appendChild(img);
                    if (thumbsEl) {
                        thumbsEl.querySelectorAll('button').forEach((b, i) => b.classList.toggle('is-active', i === idx));
                    }
                }

                if (thumbsEl) {
                    thumbsEl.innerHTML = '';
                    if (list.length > 1) {
                        thumbsEl.hidden = false;
                        list.forEach((u, i) => {
                            const b = document.createElement('button');
                            b.type = 'button';
                            const t = document.createElement('img');
                            t.src = u;
                            t.alt = 'Thumb ' + (i + 1);
                            b.appendChild(t);
                            b.addEventListener('click', () => paint(i));
                            thumbsEl.appendChild(b);
                        });
                    } else {
                        thumbsEl.hidden = true;
                    }
                }
                paint(activeIdx);
                showPreviewModal();
            };
        })();
        (function () {
            const toMediaUrl = (p) => !p ? '' : (String(p).startsWith('http') ? String(p) : '/storage/' + String(p).replace(/^\/+/, ''));
            const baseFileName = (p) => {
                const clean = String(p || '').split('?')[0].split('/').pop() || 'file';
                return clean;
            };

            function renderVideoFileBar(prefix, state) {
                const list = document.getElementById(prefix + 'TourFileList');
                const input = document.getElementById(prefix + 'TourVideo');
                const hint = document.getElementById(prefix + 'TourHint');
                const rmInput = prefix === 'edit' ? document.getElementById('editRemoveTourVideo') : null;
                if (!list || !input) return;

                list.innerHTML = '';
                const pickedFile = input.files && input.files[0] ? input.files[0] : null;
                const hasExisting = !!(state && state.existingVideo && (!rmInput || rmInput.value !== '1'));

                if (pickedFile) {
                    if (rmInput) rmInput.value = '0';
                    const pill = document.createElement('span');
                    pill.className = 'unit-file-pill is-new';
                    const nameSpan = document.createElement('span');
                    nameSpan.className = 'unit-file-name';
                    nameSpan.textContent = pickedFile.name;
                    nameSpan.title = pickedFile.name;
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.className = 'unit-file-rm';
                    rm.innerHTML = '&times;';
                    rm.title = 'Remove selected file';
                    rm.addEventListener('click', () => {
                        input.value = '';
                        renderVideoFileBar(prefix, state);
                    });
                    pill.appendChild(nameSpan);
                    pill.appendChild(rm);
                    list.appendChild(pill);
                    if (hint) hint.textContent = 'New video selected. Click × to clear or Save to upload.';
                } else if (hasExisting) {
                    const vUrl = toMediaUrl(state.existingVideo);
                    const fname = baseFileName(state.existingVideo);
                    const pill = document.createElement('span');
                    pill.className = 'unit-file-pill';
                    const nameBtn = document.createElement('button');
                    nameBtn.type = 'button';
                    nameBtn.className = 'unit-file-name';
                    nameBtn.textContent = fname;
                    nameBtn.title = 'Click to watch ' + fname;
                    nameBtn.addEventListener('click', () => openUnitVideoPreview(state.unitName, vUrl));
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.className = 'unit-file-rm';
                    rm.innerHTML = '&times;';
                    rm.title = 'Remove video';
                    rm.addEventListener('click', () => {
                        if (rmInput) rmInput.value = '1';
                        renderVideoFileBar(prefix, state);
                    });
                    pill.appendChild(nameBtn);
                    pill.appendChild(rm);
                    list.appendChild(pill);
                    if (hint) hint.textContent = 'Click the filename to watch, click × to delete, or choose a new file to replace it.';
                } else {
                    const empty = document.createElement('span');
                    empty.className = 'unit-file-empty';
                    empty.textContent = 'No file chosen';
                    list.appendChild(empty);
                    if (hint) {
                        hint.textContent = (rmInput && rmInput.value === '1' && state?.existingVideo)
                            ? 'Video removed. Click Save changes to apply.'
                            : 'Optional. MP4, WebM, or MOV, up to 200 MB.';
                    }
                }
            }

            function renderPhotoFileBar(prefix, state) {
                const list = document.getElementById(prefix + 'PhotoFileList');
                const input = document.getElementById(prefix + 'Photos');
                const hint = document.getElementById(prefix + 'PhotoHint');
                const rmHost = prefix === 'edit' ? document.getElementById('editRemovedImagesInputs') : null;
                if (!list || !input) return;

                if (rmHost && state) {
                    rmHost.innerHTML = '';
                    (state.removedPhotos || []).forEach((rawPath) => {
                        const h = document.createElement('input');
                        h.type = 'hidden';
                        h.name = 'remove_images[]';
                        h.value = rawPath;
                        rmHost.appendChild(h);
                    });
                }

                list.innerHTML = '';
                const existing = (state && Array.isArray(state.existingPhotos)) ? state.existingPhotos : [];
                const pickedFiles = input.files ? Array.from(input.files) : [];

                if (existing.length === 0 && pickedFiles.length === 0) {
                    const empty = document.createElement('span');
                    empty.className = 'unit-file-empty';
                    empty.textContent = 'No file chosen';
                    list.appendChild(empty);
                    if (hint) {
                        hint.textContent = (state && state.removedPhotos && state.removedPhotos.length > 0)
                            ? 'Photos removed. Click Save changes to apply.'
                            : 'Optional. JPG, PNG, or WebP under 5 MB each. You can pick several.';
                    }
                    return;
                }

                const existingUrls = existing.map(toMediaUrl);
                existing.forEach((rawPath, idx) => {
                    const fname = baseFileName(rawPath);
                    const pill = document.createElement('span');
                    pill.className = 'unit-file-pill';
                    const nameBtn = document.createElement('button');
                    nameBtn.type = 'button';
                    nameBtn.className = 'unit-file-name';
                    nameBtn.textContent = fname;
                    nameBtn.title = 'Click to view ' + fname;
                    nameBtn.addEventListener('click', () => openUnitPhotoPreview(state.unitName, existingUrls, idx));
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.className = 'unit-file-rm';
                    rm.innerHTML = '&times;';
                    rm.title = 'Remove photo';
                    rm.addEventListener('click', () => {
                        state.existingPhotos.splice(idx, 1);
                        state.removedPhotos.push(rawPath);
                        renderPhotoFileBar(prefix, state);
                    });
                    pill.appendChild(nameBtn);
                    pill.appendChild(rm);
                    list.appendChild(pill);
                });

                pickedFiles.forEach((file, fIdx) => {
                    const pill = document.createElement('span');
                    pill.className = 'unit-file-pill is-new';
                    const nameSpan = document.createElement('span');
                    nameSpan.className = 'unit-file-name';
                    nameSpan.textContent = file.name;
                    nameSpan.title = file.name;
                    const rm = document.createElement('button');
                    rm.type = 'button';
                    rm.className = 'unit-file-rm';
                    rm.innerHTML = '&times;';
                    rm.title = 'Remove selected file';
                    rm.addEventListener('click', () => {
                        try {
                            const dt = new DataTransfer();
                            Array.from(input.files).forEach((f, i) => { if (i !== fIdx) dt.items.add(f); });
                            input.files = dt.files;
                        } catch (e) {
                            input.value = '';
                        }
                        renderPhotoFileBar(prefix, state);
                    });
                    pill.appendChild(nameSpan);
                    pill.appendChild(rm);
                    list.appendChild(pill);
                });

                const totalCount = existing.length + pickedFiles.length;
                if (hint) {
                    hint.textContent = `${totalCount} ${totalCount === 1 ? 'photo' : 'photos'} attached. Click filename to view or × to remove.`;
                }
            }

            window.syncEditMediaFileBars = function () {
                const st = window.__editUnitMedia || { unitName: 'Unit', existingVideo: null, existingPhotos: [], removedPhotos: [] };
                renderVideoFileBar('edit', st);
                renderPhotoFileBar('edit', st);
            };

            document.getElementById('editTourVideo')?.addEventListener('change', () => window.syncEditMediaFileBars());
            document.getElementById('editPhotos')?.addEventListener('change', () => window.syncEditMediaFileBars());

            document.getElementById('createTourVideo')?.addEventListener('change', () => renderVideoFileBar('create', null));
            document.getElementById('createPhotos')?.addEventListener('change', () => renderPhotoFileBar('create', null));
            document.getElementById('createUnitModal')?.addEventListener('show.bs.modal', () => {
                const form = document.querySelector('#createUnitModal form');
                if (form) {
                    form.querySelectorAll('input[type="text"], input[type="number"], textarea').forEach((el) => {
                        el.value = '';
                        el.setCustomValidity?.('');
                    });
                    form.querySelectorAll('select').forEach((sel) => {
                        sel.selectedIndex = 0;
                    });
                    form.querySelectorAll('input[type="checkbox"].js-amenity-check').forEach((cb) => {
                        cb.checked = false;
                    });
                    form.querySelectorAll('input[type="file"]').forEach((fi) => {
                        fi.value = '';
                    });
                    const autoHr = document.getElementById('createAutoHourly');
                    if (autoHr) autoHr.checked = true;
                    const hiddenUnitNo = document.getElementById('createUnitNumber');
                    if (hiddenUnitNo) hiddenUnitNo.value = '';
                    const amenityTxt = form.querySelector('.js-amenity-dd-text');
                    if (amenityTxt) {
                        amenityTxt.textContent = 'Select amenities';
                        amenityTxt.classList.add('is-placeholder');
                    }
                    const hint = document.getElementById('createUnitNoHint');
                    if (hint) hint.textContent = '';
                    const wrap = document.getElementById('createUnitNoWrap');
                    if (wrap) wrap.classList.remove('is-taken');
                }
                renderVideoFileBar('create', null);
                renderPhotoFileBar('create', null);
            });
        })();
    </script>

@endsection