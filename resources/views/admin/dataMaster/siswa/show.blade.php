@extends('layouts.appui')

@section('title')
    <title>Detail Siswa - {{ $siswa->nama_lengkap }}</title>
@endsection

@pushOnce('css')
    <style>
        .siswa-hero {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 58%, #334155 100%);
            border-radius: 16px;
            padding: 1.35rem 1.6rem;
            color: #ffffff;
            position: relative;
            overflow: hidden;
            box-shadow: 0 12px 26px -6px rgba(15, 23, 42, 0.28);
        }

        .siswa-hero::after {
            content: '';
            position: absolute;
            top: -55px;
            right: -55px;
            width: 210px;
            height: 210px;
            border-radius: 9999px;
            background: radial-gradient(circle, rgba(249, 115, 22, 0.24) 0%, rgba(249, 115, 22, 0) 70%);
            pointer-events: none;
        }

        .siswa-hero-inner {
            position: relative;
            z-index: 1;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 1.25rem;
        }

        .siswa-hero-left {
            display: flex;
            align-items: center;
            gap: 1.1rem;
            min-width: 0;
            flex: 1 1 380px;
        }

        .siswa-avatar {
            width: 78px;
            height: 78px;
            border-radius: 18px;
            object-fit: cover;
            border: 3px solid rgba(255, 255, 255, 0.24);
            box-shadow: 0 8px 18px rgba(0, 0, 0, 0.24);
            flex-shrink: 0;
        }

        .siswa-avatar-fallback {
            width: 78px;
            height: 78px;
            border-radius: 18px;
            background: linear-gradient(135deg, #ea580c 0%, #f59e0b 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            font-weight: 800;
            color: #ffffff;
            border: 3px solid rgba(255, 255, 255, 0.24);
            box-shadow: 0 8px 18px rgba(234, 88, 12, 0.35);
            flex-shrink: 0;
        }

        .siswa-hero-chips {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.45rem;
            margin-top: 0.45rem;
        }

        .siswa-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.24rem 0.6rem;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.15);
            font-size: 0.77rem;
            font-weight: 600;
            color: #e2e8f0;
            text-decoration: none;
        }

        a.siswa-chip:hover {
            background: rgba(249, 115, 22, 0.28);
            border-color: rgba(251, 146, 60, 0.55);
            color: #ffffff;
        }

        .siswa-hero-right {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 0.65rem;
            flex-shrink: 0;
        }

        .siswa-quick-links {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
            justify-content: flex-end;
        }

        .siswa-quick-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.36rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.76rem;
            font-weight: 700;
            text-decoration: none;
            transition: transform 0.15s ease, opacity 0.15s ease;
        }

        .siswa-quick-btn:hover {
            transform: translateY(-1px);
            opacity: 0.92;
        }

        .siswa-quick-wa {
            background-color: #16a34a;
            color: #ffffff;
        }

        .siswa-quick-mail {
            background-color: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.24);
            color: #ffffff;
        }

        .siswa-kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(68px, 1fr));
            gap: 0.5rem;
        }

        .siswa-kpi-box {
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.13);
            border-radius: 10px;
            padding: 0.45rem 0.65rem;
            text-align: center;
        }

        .siswa-kpi-val {
            font-size: 0.9rem;
            font-weight: 800;
            color: #ffffff;
            line-height: 1.2;
        }

        .siswa-kpi-lbl {
            font-size: 0.66rem;
            color: #cbd5e1;
            font-weight: 600;
            margin-top: 0.12rem;
            white-space: nowrap;
        }

        /* Modern Segmented Tabs Card */
        .siswa-tabs-card {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            box-shadow: 0 4px 16px -4px rgba(15, 23, 42, 0.06);
            overflow: hidden;
        }

        .siswa-tabs-header {
            padding: 0.75rem 1.25rem;
            background-color: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }

        .siswa-tablist {
            display: flex;
            flex-wrap: nowrap;
            align-items: center;
            gap: 0.35rem;
            overflow-x: auto;
            scrollbar-width: none;
            -webkit-overflow-scrolling: touch;
        }

        .siswa-tablist::-webkit-scrollbar {
            display: none;
        }

        .siswa-tab-btn {
            display: inline-flex;
            align-items: center;
            flex: 0 0 auto;
            gap: 0.42rem;
            padding: 0.48rem 0.85rem;
            border-radius: 9px;
            border: 1px solid transparent;
            background-color: transparent;
            color: #475569;
            font-size: 0.81rem;
            font-weight: 600;
            white-space: nowrap;
            cursor: pointer;
            transition: all 0.15s ease;
        }

        .siswa-tabs-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.4rem;
            padding: 0.5rem 1.25rem;
            background-color: #ffffff;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.78rem;
            color: #64748b;
        }

        .siswa-tab-btn:hover {
            background-color: #ffffff;
            color: #0f172a;
            border-color: #e2e8f0;
        }

        .siswa-tab-btn.is-active {
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
            color: #ffffff;
            box-shadow: 0 4px 10px -2px rgba(234, 88, 12, 0.35);
        }

        .siswa-tabs-body {
            padding: 1.25rem;
        }

        .siswa-tab-panel {
            display: none;
        }

        .siswa-tab-panel.is-active {
            display: block;
        }

        .siswa-grid-2 {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 1.15rem;
        }

        .siswa-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 1rem;
        }

        .siswa-subcard {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1rem 1.15rem;
        }

        .siswa-subcard-title {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.8rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #ea580c;
            padding-bottom: 0.55rem;
            margin-bottom: 0.7rem;
            border-bottom: 1.5px solid #fed7aa;
        }

        .siswa-kv-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem 1rem;
        }

        .siswa-kv-item.is-full {
            grid-column: 1 / -1;
        }

        .siswa-kv-label {
            font-size: 0.72rem;
            font-weight: 600;
            color: #64748b;
            margin-bottom: 0.12rem;
        }

        .siswa-kv-value {
            font-size: 0.86rem;
            font-weight: 600;
            color: #0f172a;
            word-break: break-word;
        }

        .siswa-metric-chips {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 0.5rem;
            margin-top: 0.85rem;
            padding-top: 0.75rem;
            border-top: 1px dashed #cbd5e1;
        }

        .siswa-metric-chip {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 9px;
            padding: 0.45rem 0.55rem;
            text-align: center;
        }

        .siswa-metric-chip-val {
            font-size: 0.84rem;
            font-weight: 700;
            color: #0f172a;
        }

        .siswa-metric-chip-lbl {
            font-size: 0.68rem;
            color: #64748b;
            font-weight: 600;
        }

        .siswa-family-card {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
        }

        .siswa-family-header {
            padding: 0.75rem 1rem;
            font-size: 0.85rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .siswa-family-ayah .siswa-family-header {
            background-color: #eff6ff;
            color: #1d4ed8;
        }

        .siswa-family-ibu .siswa-family-header {
            background-color: #fdf2f8;
            color: #be185d;
        }

        .siswa-family-wali .siswa-family-header {
            background-color: #fff7ed;
            color: #c2410c;
        }

        .siswa-family-rows {
            padding: 0.35rem 1rem 0.6rem;
        }

        .siswa-family-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.46rem 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.82rem;
        }

        .siswa-family-row:last-child {
            border-bottom: none;
        }

        .siswa-family-row-label {
            color: #64748b;
            font-weight: 500;
            flex-shrink: 0;
        }

        .siswa-family-row-val {
            color: #0f172a;
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }

        @media (max-width: 1199.98px) {
            .siswa-tablist {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 0.45rem;
                overflow-x: visible;
            }

            .siswa-tab-btn {
                width: 100%;
                justify-content: center;
                text-align: center;
                background-color: #ffffff;
                border-color: #e2e8f0;
            }

            .siswa-tab-btn.is-active {
                border-color: transparent;
            }
        }

        @media (max-width: 991.98px) {
            .siswa-grid-2,
            .siswa-grid-3 {
                grid-template-columns: 1fr;
            }

            .siswa-hero-right {
                align-items: flex-start;
                width: 100%;
            }

            .siswa-quick-links {
                justify-content: flex-start;
            }

            .siswa-kpi-strip {
                width: 100%;
            }

            .siswa-metric-chips {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 639.98px) {
            .siswa-tabs-header {
                padding: 0.65rem 0.85rem;
            }

            .siswa-tablist {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 0.4rem;
            }

            .siswa-tab-btn {
                padding: 0.5rem 0.55rem;
                font-size: 0.75rem;
                line-height: 1.25;
                white-space: normal;
            }
        }

        @media (max-width: 575.98px) {
            .siswa-hero-left {
                flex-direction: column;
                align-items: flex-start;
            }

            .siswa-kv-grid {
                grid-template-columns: 1fr;
            }

            .siswa-kpi-strip {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        /* Statistik Terpadu Tab Styles */
        .ss-toolbar {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            gap: 0.85rem;
            padding-bottom: 0.95rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }

        .ss-toolbar-heading {
            min-width: 0;
        }

        .ss-toolbar-title {
            font-size: 1rem;
            font-weight: 800;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }

        .ss-toolbar-sub {
            font-size: 0.78rem;
            color: #64748b;
            margin-top: 0.15rem;
        }

        .ss-toolbar-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
            width: 100%;
        }

        .ss-toolbar-filters,
        .ss-toolbar-actions {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
            max-width: 100%;
        }

        .ss-toolbar-controls .s2-wrapper {
            width: auto !important;
            min-width: 215px;
            max-width: 280px;
            flex: 0 0 auto;
        }

        .ss-segment {
            display: inline-flex;
            align-items: center;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 3px;
            gap: 3px;
            flex: 0 0 auto;
        }

        .ss-seg-btn {
            border: none;
            background: transparent;
            color: #475569;
            font-size: 0.78rem;
            font-weight: 600;
            padding: 0.34rem 0.72rem;
            border-radius: 7px;
            cursor: pointer;
            transition: all 0.15s ease;
            white-space: nowrap;
        }

        .ss-seg-btn:hover {
            color: #0f172a;
        }

        .ss-seg-btn.is-active {
            background: linear-gradient(135deg, #ea580c 0%, #d97706 100%);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(234, 88, 12, 0.3);
        }

        .ss-period-select {
            display: inline-block !important;
            width: auto !important;
            min-width: 215px;
            max-width: 280px;
            height: 36px;
            padding: 0.35rem 2rem 0.35rem 0.75rem;
            font-size: 0.79rem;
            font-weight: 600;
            color: #0f172a;
            background-color: #ffffff;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            cursor: pointer;
            flex: 0 0 auto;
            appearance: auto;
        }

        .ss-period-select:focus {
            outline: none;
            border-color: #ea580c;
            box-shadow: 0 0 0 3px rgba(234, 88, 12, 0.16);
        }

        .ss-pdf-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            height: 36px;
            padding: 0 0.9rem;
            font-size: 0.79rem;
            font-weight: 700;
            color: #ffffff !important;
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            border: none;
            border-radius: 9px;
            text-decoration: none !important;
            box-shadow: 0 2px 6px rgba(220, 38, 38, 0.25);
            white-space: nowrap;
            flex: 0 0 auto;
        }

        .ss-pdf-btn:hover {
            opacity: 0.92;
        }

        .ss-rapor-dropdown {
            flex: 0 0 auto;
        }

        .ss-rapor-dropdown .action-dropdown-toggle.ss-rapor-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.45rem;
            width: auto;
            height: 36px;
            padding: 0 0.9rem;
            font-size: 0.79rem;
            font-weight: 700;
            color: #ffffff !important;
            background: linear-gradient(135deg, #0f766e 0%, #0d9488 100%) !important;
            border: none;
            border-radius: 9px;
            box-shadow: 0 2px 6px rgba(15, 118, 110, 0.25);
            white-space: nowrap;
            cursor: pointer;
        }

        .ss-rapor-dropdown .action-dropdown-toggle.ss-rapor-btn:hover,
        .ss-rapor-dropdown .action-dropdown-toggle.ss-rapor-btn[aria-expanded="true"] {
            opacity: 0.94;
            color: #ffffff !important;
            background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%) !important;
            box-shadow: 0 4px 10px rgba(15, 118, 110, 0.3);
        }

        .ss-rapor-dropdown .action-dropdown-menu.ss-rapor-menu {
            min-width: 300px;
            padding: 0.45rem;
        }

        .ss-rapor-menu-header {
            padding: 0.35rem 0.65rem 0.45rem;
            margin-bottom: 0.25rem;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #64748b;
        }

        .ss-rapor-dropdown .action-dropdown-item.ss-rapor-item {
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.52rem 0.65rem;
            font-weight: 600;
        }

        .ss-rapor-item-label {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            min-width: 0;
        }

        .ss-rapor-item.is-locked {
            color: #64748b !important;
            background-color: #f8fafc;
        }

        .ss-rapor-item.is-locked:hover {
            background-color: #fff7ed;
            color: #9a3412 !important;
        }

        .ss-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.85rem;
        }

        .ss-kpi-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 0.9rem 1rem;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }

        .ss-kpi-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }

        .ss-kpi-label {
            font-size: 0.69rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
        }

        .ss-kpi-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 8px;
            font-size: 0.82rem;
            flex-shrink: 0;
        }

        .ss-kpi-value {
            font-size: 1.38rem;
            font-weight: 800;
            line-height: 1.2;
            margin-top: 0.4rem;
        }

        .ss-kpi-sub {
            font-size: 0.73rem;
            color: #64748b;
            margin-top: 0.28rem;
            line-height: 1.35;
        }

        .ss-section-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 1rem 1.1rem;
            margin-top: 1rem;
        }

        .ss-section-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
            margin-bottom: 0.85rem;
        }

        .ss-section-title {
            font-size: 0.9rem;
            font-weight: 800;
            color: #0f172a;
        }

        .ss-legend {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.85rem;
            font-size: 0.75rem;
            color: #475569;
            font-weight: 600;
        }

        .ss-dot {
            display: inline-block;
            width: 9px;
            height: 9px;
            border-radius: 999px;
            margin-right: 4px;
        }

        .ss-chart-scroll {
            overflow-x: auto;
            padding-bottom: 0.35rem;
        }

        .ss-chart-row {
            display: flex;
            align-items: stretch;
            gap: 0.75rem;
            min-width: max-content;
        }

        .ss-chart-col {
            border: 1px solid #e2e8f0;
            background: #ffffff;
            border-radius: 11px;
            padding: 0.65rem 0.8rem;
            min-width: 132px;
            text-align: center;
            cursor: pointer;
            transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease;
        }

        .ss-chart-col:hover,
        .ss-chart-col.is-selected {
            border-color: #ea580c;
            box-shadow: 0 4px 12px rgba(234, 88, 12, 0.14);
            background: #fff7ed;
        }

        .ss-chart-bars {
            display: flex;
            align-items: flex-end;
            justify-content: center;
            gap: 6px;
            padding-bottom: 4px;
            border-bottom: 1.5px solid #cbd5e1;
        }

        .ss-bar-wrap {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 34px;
        }

        .ss-bar-val {
            font-size: 0.64rem;
            font-weight: 700;
            color: #475569;
            margin-bottom: 4px;
            white-space: nowrap;
            line-height: 1;
        }

        .ss-bar-track {
            width: 100%;
            height: 72px;
            display: flex;
            align-items: flex-end;
            justify-content: center;
        }

        .ss-bar {
            width: 15px;
            border-radius: 4px 4px 0 0;
            min-height: 3px;
        }

        .ss-bar-nilai { background: linear-gradient(180deg, #f97316, #ea580c); }
        .ss-bar-hadir { background: linear-gradient(180deg, #34d399, #059669); }
        .ss-bar-t2q { background: linear-gradient(180deg, #60a5fa, #2563eb); }

        .ss-chart-label {
            font-size: 0.74rem;
            font-weight: 800;
            color: #0f172a;
            margin-top: 0.45rem;
        }

        .ss-chart-sub {
            font-size: 0.68rem;
            color: #64748b;
            margin-top: 0.1rem;
        }

        .ss-table-wrap {
            overflow-x: auto;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            background: #ffffff;
        }

        .ss-table {
            width: 100%;
            border-collapse: collapse;
            margin: 0;
        }

        .ss-table th {
            padding: 0.52rem 0.65rem;
            font-size: 0.69rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #475569;
            background-color: #f1f5f9;
            border-bottom: 1px solid #cbd5e1;
            white-space: nowrap;
        }

        .ss-table td {
            padding: 0.52rem 0.65rem;
            font-size: 0.79rem;
            color: #1e293b;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        .ss-table tbody tr:last-child td {
            border-bottom: none;
        }

        .ss-table tbody tr:hover {
            background-color: #f8fafc;
        }

        .ss-table tbody tr.is-row-active {
            background-color: #fff7ed;
        }

        .ss-table tbody tr.is-row-active td:first-child {
            box-shadow: inset 3px 0 0 #ea580c;
        }

        .ss-pick-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0.28rem 0.65rem;
            font-size: 0.72rem;
            font-weight: 600;
            border-radius: 7px;
            border: 1px solid #cbd5e1;
            background-color: #ffffff;
            color: #334155;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.15s ease;
        }

        .ss-pick-btn:hover {
            border-color: #ea580c;
            color: #c2410c;
        }

        .ss-pick-btn.is-active {
            background-color: #ea580c;
            border-color: #ea580c;
            color: #ffffff;
        }

        .ss-focus-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.65rem;
            background: linear-gradient(135deg, #fff7ed 0%, #fffbeb 100%);
            border: 1px solid #fed7aa;
            border-radius: 12px;
            padding: 0.85rem 1.05rem;
            margin-top: 1rem;
        }

        .ss-t2q-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.65rem;
            margin-bottom: 0.75rem;
        }

        .ss-t2q-box {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 0.7rem 0.85rem;
            font-size: 0.79rem;
        }

        .ss-recent-list {
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .ss-recent-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
            padding: 0.42rem 0;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.77rem;
        }

        .ss-recent-item:last-child {
            border-bottom: none;
        }

        .ss-note-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-left: 3px solid #f59e0b;
            border-radius: 8px;
            padding: 0.6rem 0.75rem;
            font-size: 0.79rem;
            color: #78350f;
        }

        .ss-subblock {
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px dashed #cbd5e1;
        }

        @media (max-width: 991.98px) {
            .ss-kpi-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 575.98px) {
            .ss-kpi-grid,
            .ss-t2q-grid {
                grid-template-columns: 1fr;
            }

            .ss-toolbar-filters,
            .ss-toolbar-actions {
                width: 100%;
            }

            .ss-period-select {
                width: 100% !important;
                max-width: none;
            }

            .ss-pdf-btn,
            .ss-rapor-dropdown,
            .ss-rapor-dropdown .action-dropdown-toggle.ss-rapor-btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
@endPushOnce

@section('content')
    @php
        $showAdminLinks = $showAdminLinks ?? true;
        $backUrl = $backUrl ?? route('siswa.index');
        $backLabel = $backLabel ?? 'Kembali ke Daftar';
        $anggotaKelas = $anggotaKelas ?? null;
        $displayKelas = $anggotaKelas?->kelas ?? $siswa->kelas;
        $displayAngkatan = $siswa->relationLoaded('angkatan') ? $siswa->getRelation('angkatan') : null;
        $prestasiList = $prestasiList
            ?? ($siswa->relationLoaded('prestasi') ? $siswa->getRelation('prestasi') : collect());
        $mutasiList = $mutasiList
            ?? ($siswa->relationLoaded('mutasiRiwayat') ? $siswa->getRelation('mutasiRiwayat') : collect());
        $statistikTabActive = (bool) ($statistikTabActive ?? false);
        $statistikPayload = $statistikPayload ?? null;
        $statistikEndpointUrl = $statistikEndpointUrl ?? ($showAdminLinks && $siswa?->getKey() && \Illuminate\Support\Facades\Route::has('siswa.statistik')
            ? route('siswa.statistik', $siswa)
            : (! $showAdminLinks && $anggotaKelas?->getKey() && \Illuminate\Support\Facades\Route::has('wali-kelas.anggota-kelas.statistik')
                ? route('wali-kelas.anggota-kelas.statistik', $anggotaKelas)
                : null));
        $statistikPdfUrl = $statistikPdfUrl ?? ($showAdminLinks && $siswa?->getKey() && \Illuminate\Support\Facades\Route::has('siswa.statistik.pdf')
            ? route('siswa.statistik.pdf', $siswa)
            : (! $showAdminLinks && $anggotaKelas?->getKey() && \Illuminate\Support\Facades\Route::has('wali-kelas.anggota-kelas.statistik.pdf')
                ? route('wali-kelas.anggota-kelas.statistik.pdf', $anggotaKelas)
                : null));
        $statistikRaporUrl = $statistikRaporUrl ?? ($showAdminLinks && $siswa?->getKey() && \Illuminate\Support\Facades\Route::has('siswa.statistik.rapor-pdf')
            ? route('siswa.statistik.rapor-pdf', $siswa)
            : (! $showAdminLinks && $anggotaKelas?->getKey() && \Illuminate\Support\Facades\Route::has('wali-kelas.anggota-kelas.statistik.rapor-pdf')
                ? route('wali-kelas.anggota-kelas.statistik.rapor-pdf', $anggotaKelas)
                : null));

        $keluargaGroups = [
            'ayah' => [
                'title' => 'Data Ayah',
                'icon' => 'fa-male',
                'modifier' => 'siswa-family-ayah',
                'jenjang' => $siswa->jenjangPendidikanAyah?->nama_jenjang_pendidikan,
                'pekerjaan' => $siswa->pekerjaanAyah?->nama_pekerjaan,
                'penghasilan' => $siswa->penghasilanAyah?->nama_penghasilan,
                'khusus' => $siswa->berkebutuhanKhususAyah?->nama_berkebutuhan_khusus,
            ],
            'ibu' => [
                'title' => 'Data Ibu',
                'icon' => 'fa-female',
                'modifier' => 'siswa-family-ibu',
                'jenjang' => $siswa->jenjangPendidikanIbu?->nama_jenjang_pendidikan,
                'pekerjaan' => $siswa->pekerjaanIbu?->nama_pekerjaan,
                'penghasilan' => $siswa->penghasilanIbu?->nama_penghasilan,
                'khusus' => $siswa->berkebutuhanKhususIbu?->nama_berkebutuhan_khusus,
            ],
            'wali' => [
                'title' => 'Data Wali',
                'icon' => 'fa-user-shield',
                'modifier' => 'siswa-family-wali',
                'jenjang' => $siswa->jenjangPendidikanWali?->nama_jenjang_pendidikan,
                'pekerjaan' => $siswa->pekerjaanWali?->nama_pekerjaan,
                'penghasilan' => $siswa->penghasilanWali?->nama_penghasilan,
                'khusus' => $siswa->berkebutuhanKhususWali?->nama_berkebutuhan_khusus,
            ],
        ];
    @endphp

    <div class="app-main__inner">
        <div class="app-page-title">
            <div class="page-title-wrapper">
                <div class="page-title-heading">
                    <div class="page-title-icon text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 12px;">
                        <i class="pe-7s-study" style="color: white;"></i>
                    </div>
                    <div>
                        Detail Data Siswa
                        <div class="page-title-subheading">
                            Profil ringkas biodata, akademik, kontak, kesehatan, serta orang tua/wali siswa.
                        </div>
                    </div>
                </div>

                <div class="page-title-actions d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                    @if ($showAdminLinks && $siswa?->getKey() && \Illuminate\Support\Facades\Route::has('siswa.kartu-pelajar.single'))
                        <a href="{{ route('siswa.kartu-pelajar.single', $siswa) }}" target="_blank" rel="noopener"
                            class="btn btn-outline-secondary shadow-sm font-weight-semibold" style="border-radius: 8px;">
                            <i class="fa fa-id-card mr-1"></i> Kartu Pelajar
                        </a>
                    @endif
                    @if ($showAdminLinks)
                        <a href="{{ route('siswa.edit', $siswa) }}" class="btn btn-primary shadow-sm" style="border-radius: 8px;">
                            <i class="fa fa-edit mr-1"></i> Edit Data
                        </a>
                    @endif
                    <a href="{{ $backUrl }}" class="btn text-white shadow-sm"
                        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px;">
                        <i class="fa fa-reply mr-1"></i> {{ $backLabel }}
                    </a>
                </div>
            </div>
        </div>

        <!-- COMPACT PROFILE HERO -->
        <div class="siswa-hero mb-4">
            <div class="siswa-hero-inner">
                <div class="siswa-hero-left">
                    @if ($siswa->avatar_url)
                        <img src="{{ $siswa->avatar_url }}" alt="{{ $siswa->nama_lengkap }}" class="siswa-avatar">
                    @else
                        <div class="siswa-avatar-fallback">
                            {{ $siswa->inisial_nama }}
                        </div>
                    @endif

                    <div style="min-width: 0;">
                        <div class="d-flex flex-wrap align-items-center mb-1" style="gap: 0.35rem;">
                            <span class="badge {{ $siswa->status_badge_class }} px-2 py-1 font-weight-bold">
                                {{ $siswa->status }}
                            </span>
                            <span class="badge badge-info px-2 py-1 font-weight-bold">
                                {{ $siswa->jenis_kelamin_label }}
                            </span>
                            @if ($siswa->jenis_pendaftaran)
                                <span class="badge badge-secondary px-2 py-1 font-weight-bold">
                                    {{ $siswa->jenis_pendaftaran }}
                                </span>
                            @endif
                        </div>

                        <h3 class="font-weight-bold text-white mb-0" style="font-size: 1.38rem; line-height: 1.25;">
                            {{ $siswa->nama_lengkap }}
                        </h3>

                        <div class="siswa-hero-chips">
                            <span class="siswa-chip">
                                <i class="fa fa-id-badge text-warning"></i> NIS: {{ $siswa->nis }}
                            </span>
                            @if ($siswa->nisn)
                                <span class="siswa-chip">
                                    <i class="fa fa-fingerprint text-info"></i> NISN: {{ $siswa->nisn }}
                                </span>
                            @endif
                            @if ($displayKelas)
                                @if ($showAdminLinks && $displayKelas->id)
                                    <a href="{{ route('kelas.show', $displayKelas) }}" class="siswa-chip"
                                        title="Lihat detail kelas">
                                        <i class="fa fa-school text-success"></i>
                                        {{ $displayKelas->nama_kelas }} ({{ $displayKelas->jenjang_kelas }})
                                    </a>
                                @else
                                    <span class="siswa-chip">
                                        <i class="fa fa-school text-success"></i>
                                        {{ $displayKelas->nama_kelas }} ({{ $displayKelas->jenjang_kelas }})
                                    </span>
                                @endif
                            @endif
                            @if ($displayAngkatan)
                                @if ($showAdminLinks && $displayAngkatan->id && \Illuminate\Support\Facades\Route::has('angkatan.show'))
                                    <a href="{{ route('angkatan.show', $displayAngkatan) }}" class="siswa-chip" title="Lihat detail angkatan">
                                        <i class="fa fa-layer-group text-info"></i>
                                        {{ $displayAngkatan->display_label }}
                                    </a>
                                @else
                                    <span class="siswa-chip">
                                        <i class="fa fa-layer-group text-info"></i>
                                        {{ $displayAngkatan->display_label }}
                                    </span>
                                @endif
                            @endif
                            @if ($anggotaKelas?->pendaftaran)
                                <span class="siswa-chip">
                                    <i class="fa fa-tag text-warning"></i> {{ $anggotaKelas->pendaftaran }}
                                </span>
                            @endif
                            @if ($prestasiList->isNotEmpty())
                                <span class="siswa-chip">
                                    <i class="fa fa-trophy text-warning"></i> {{ $prestasiList->count() }} Prestasi
                                </span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="siswa-hero-right">
                    @if ($siswa->whatsapp || $siswa->email)
                        <div class="siswa-quick-links">
                            @if ($siswa->whatsapp)
                                <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $siswa->whatsapp) }}"
                                    target="_blank" rel="noopener" class="siswa-quick-btn siswa-quick-wa">
                                    <i class="fab fa-whatsapp"></i> {{ $siswa->whatsapp }}
                                </a>
                            @endif
                            @if ($siswa->email)
                                <a href="mailto:{{ $siswa->email }}" class="siswa-quick-btn siswa-quick-mail">
                                    <i class="fa fa-envelope"></i> Email
                                </a>
                            @endif
                        </div>
                    @endif

                    <div class="siswa-kpi-strip">
                        <div class="siswa-kpi-box">
                            <div class="siswa-kpi-val">{{ $siswa->tinggi_badan !== null ? $siswa->tinggi_badan . ' cm' : '-' }}</div>
                            <div class="siswa-kpi-lbl">Tinggi</div>
                        </div>
                        <div class="siswa-kpi-box">
                            <div class="siswa-kpi-val">{{ $siswa->berat_badan !== null ? $siswa->berat_badan . ' kg' : '-' }}</div>
                            <div class="siswa-kpi-lbl">Berat</div>
                        </div>
                        <div class="siswa-kpi-box">
                            <div class="siswa-kpi-val">{{ $siswa->jarak !== null ? $siswa->jarak . ' km' : '-' }}</div>
                            <div class="siswa-kpi-lbl">Jarak</div>
                        </div>
                        <div class="siswa-kpi-box">
                            <div class="siswa-kpi-val">{{ $siswa->waktu_tempuh !== null ? $siswa->waktu_tempuh . ' mnt' : '-' }}</div>
                            <div class="siswa-kpi-lbl">Tempuh</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABBED DETAIL CARD -->
        <div class="siswa-tabs-card mb-3">
            <div class="siswa-tabs-header">
                <div class="siswa-tablist" role="tablist" aria-label="Kategori detail siswa">
                    <button type="button" class="siswa-tab-btn {{ $statistikTabActive ? '' : 'is-active' }}" role="tab"
                        aria-selected="{{ $statistikTabActive ? 'false' : 'true' }}" aria-controls="panel-akademik" data-siswa-tab="akademik">
                        <i class="fa fa-graduation-cap"></i> Akademik &amp; Biodata
                    </button>
                    <button type="button" class="siswa-tab-btn {{ $statistikTabActive ? 'is-active' : '' }}" role="tab"
                        aria-selected="{{ $statistikTabActive ? 'true' : 'false' }}" aria-controls="panel-statistik" data-siswa-tab="statistik">
                        <i class="fa fa-chart-line"></i> Statistik Terpadu
                    </button>
                    <button type="button" class="siswa-tab-btn" role="tab"
                        aria-selected="false" aria-controls="panel-kontak" data-siswa-tab="kontak">
                        <i class="fa fa-map-marker-alt"></i> Kontak &amp; Alamat
                    </button>
                    <button type="button" class="siswa-tab-btn" role="tab"
                        aria-selected="false" aria-controls="panel-keluarga" data-siswa-tab="keluarga">
                        <i class="fa fa-users"></i> Orang Tua &amp; Wali
                    </button>
                    <button type="button" class="siswa-tab-btn" role="tab"
                        aria-selected="false" aria-controls="panel-prestasi" data-siswa-tab="prestasi">
                        <i class="fa fa-trophy"></i> Prestasi Siswa
                        @if ($prestasiList->isNotEmpty())
                            <span class="badge badge-warning text-dark ml-1" style="border-radius: 999px; font-size: 0.7rem;">
                                {{ $prestasiList->count() }}
                            </span>
                        @endif
                    </button>
                    <button type="button" class="siswa-tab-btn" role="tab"
                        aria-selected="false" aria-controls="panel-mutasi" data-siswa-tab="mutasi">
                        <i class="fa fa-exchange-alt"></i> Riwayat Mutasi
                        @if ($mutasiList->isNotEmpty())
                            <span class="badge badge-light border ml-1" style="border-radius: 999px; font-size: 0.7rem;">
                                {{ $mutasiList->count() }}
                            </span>
                        @endif
                    </button>
                </div>
            </div>

            @if ($siswa->karyawan)
                <div class="siswa-tabs-meta">
                    <i class="fa fa-user-tie text-warning"></i>
                    <span>Wali / Pembimbing:</span>
                    <strong class="text-slate-800">{{ $siswa->karyawan->nama_gelar }}</strong>
                </div>
            @endif

            <div class="siswa-tabs-body">
                <!-- TAB 1: AKADEMIK & BIODATA -->
                <section id="panel-akademik" class="siswa-tab-panel {{ $statistikTabActive ? '' : 'is-active' }}" role="tabpanel" data-siswa-panel="akademik">
                    <div class="siswa-grid-2">
                        <!-- Akademik & Layanan -->
                        <div class="siswa-subcard">
                            <div class="siswa-subcard-title">
                                <i class="pe-7s-notebook" style="font-size: 16px;"></i> Akademik &amp; Layanan
                            </div>
                            <div class="siswa-kv-grid">
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Kelas Saat Ini</div>
                                    <div class="siswa-kv-value">
                                        @if ($displayKelas)
                                            @if ($showAdminLinks && $displayKelas->id)
                                                <a href="{{ route('kelas.show', $displayKelas) }}" class="text-primary text-decoration-none">
                                                    {{ $displayKelas->nama_kelas }} ({{ $displayKelas->jenjang_kelas }})
                                                </a>
                                            @else
                                                {{ $displayKelas->nama_kelas }} ({{ $displayKelas->jenjang_kelas }})
                                            @endif
                                            @if ($displayKelas->tahunAjaran)
                                                <div class="small text-muted font-weight-normal">
                                                    {{ $displayKelas->tahunAjaran->nama_tahun_ajaran }} - Sem {{ $displayKelas->tahunAjaran->semester }}
                                                </div>
                                            @endif
                                        @else
                                            -
                                        @endif
                                    </div>
                                </div>

                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Angkatan Masuk Unit</div>
                                    <div class="siswa-kv-value">
                                        @if ($displayAngkatan)
                                            @if ($showAdminLinks && $displayAngkatan->id && \Illuminate\Support\Facades\Route::has('angkatan.show'))
                                                <a href="{{ route('angkatan.show', $displayAngkatan) }}" class="text-primary text-decoration-none">
                                                    {{ $displayAngkatan->display_label }}
                                                </a>
                                            @else
                                                {{ $displayAngkatan->display_label }}
                                            @endif
                                            <div class="small text-muted font-weight-normal">
                                                Tahun Masuk {{ $displayAngkatan->tahun_masuk }}
                                            </div>
                                        @else
                                            -
                                        @endif
                                    </div>
                                </div>

                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Guru Pembimbing / Wali</div>
                                    <div class="siswa-kv-value">{{ $siswa->karyawan?->nama_gelar ?? '-' }}</div>
                                </div>

                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Ekstrakurikuler</div>
                                    <div class="siswa-kv-value">
                                        @if ($siswa->ekstrakurikuler)
                                            @if ($showAdminLinks && Route::has('ekstrakurikuler.show') && $siswa->ekstrakurikuler->id)
                                                <a href="{{ route('ekstrakurikuler.show', $siswa->ekstrakurikuler) }}"
                                                    class="text-decoration-none font-weight-bold text-primary">
                                                    {{ $siswa->ekstrakurikuler->nama_ekstrakurikuler }}
                                                </a>
                                            @else
                                                {{ $siswa->ekstrakurikuler->nama_ekstrakurikuler }}
                                            @endif
                                            <div class="small text-muted font-weight-normal">Unit {{ $siswa->ekstrakurikuler->unit }}</div>
                                        @else
                                            -
                                        @endif
                                    </div>
                                </div>

                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Layanan Jemputan</div>
                                    <div class="siswa-kv-value">
                                        @if ($siswa->jemputan)
                                            @php
                                                $jemputanLabel = $siswa->jemputan->petugas?->nama_gelar ?? 'Petugas #' . $siswa->jemputan->karyawan_nipy;
                                            @endphp
                                            @if ($showAdminLinks && Route::has('jemputan.show') && $siswa->jemputan->id)
                                                <a href="{{ route('jemputan.show', $siswa->jemputan) }}"
                                                    class="text-decoration-none font-weight-bold text-slate-800">
                                                    {{ $jemputanLabel }}
                                                </a>
                                            @else
                                                {{ $jemputanLabel }}
                                            @endif
                                            <div class="small text-muted font-weight-normal">
                                                PP: {{ $siswa->jemputan->harga_pp_formatted }} • 1/2: {{ $siswa->jemputan->harga_setengah_formatted }}
                                            </div>
                                        @else
                                            -
                                        @endif
                                    </div>
                                </div>

                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Jenis Pendaftaran</div>
                                    <div class="siswa-kv-value">{{ $siswa->jenis_pendaftaran ?? '-' }}</div>
                                </div>

                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Status</div>
                                    <div class="siswa-kv-value">
                                        <span class="badge {{ $siswa->status_badge_class }} px-2 py-1">{{ $siswa->status }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Biodata & Periodik -->
                        <div class="siswa-subcard">
                            <div class="siswa-subcard-title">
                                <i class="pe-7s-user" style="font-size: 16px;"></i> Biodata &amp; Data Periodik
                            </div>
                            <div class="siswa-kv-grid">
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">NIK</div>
                                    <div class="siswa-kv-value font-mono">{{ $siswa->nik ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">No. Kartu Keluarga (KK)</div>
                                    <div class="siswa-kv-value font-mono">{{ $siswa->no_kk ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Tempat, Tanggal Lahir</div>
                                    <div class="siswa-kv-value">
                                        {{ $siswa->tempat_lahir ?? '-' }},
                                        {{ $siswa->tanggal_lahir ? $siswa->tanggal_lahir->translatedFormat('d F Y') : '-' }}
                                    </div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">No. Akta Lahir</div>
                                    <div class="siswa-kv-value">{{ $siswa->akta_lahir ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Agama &amp; Kewarganegaraan</div>
                                    <div class="siswa-kv-value">
                                        {{ $siswa->agama ?? '-' }}
                                        @if ($siswa->kewarganegaraan || $siswa->nama_negara)
                                            • {{ $siswa->kewarganegaraan ?? '-' }}
                                            @if ($siswa->nama_negara)
                                                ({{ $siswa->nama_negara }})
                                            @endif
                                        @endif
                                    </div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Berkebutuhan Khusus</div>
                                    <div class="siswa-kv-value">{{ $siswa->berkebutuhanKhusus?->nama_berkebutuhan_khusus ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Anak Ke / Jml Saudara</div>
                                    <div class="siswa-kv-value">
                                        {{ $siswa->anak_ke ?? '-' }} dari {{ $siswa->jumlah_saudara ?? '-' }} bersaudara
                                    </div>
                                </div>
                            </div>

                            <div class="siswa-metric-chips">
                                <div class="siswa-metric-chip">
                                    <div class="siswa-metric-chip-val">{{ $siswa->tinggi_badan !== null ? $siswa->tinggi_badan . ' cm' : '-' }}</div>
                                    <div class="siswa-metric-chip-lbl">Tinggi Badan</div>
                                </div>
                                <div class="siswa-metric-chip">
                                    <div class="siswa-metric-chip-val">{{ $siswa->berat_badan !== null ? $siswa->berat_badan . ' kg' : '-' }}</div>
                                    <div class="siswa-metric-chip-lbl">Berat Badan</div>
                                </div>
                                <div class="siswa-metric-chip">
                                    <div class="siswa-metric-chip-val">{{ $siswa->lingkar_kepala !== null ? $siswa->lingkar_kepala . ' cm' : '-' }}</div>
                                    <div class="siswa-metric-chip-lbl">Lingkar Kepala</div>
                                </div>
                                <div class="siswa-metric-chip">
                                    <div class="siswa-metric-chip-val">{{ $siswa->jarak !== null ? $siswa->jarak . ' km' : '-' }}</div>
                                    <div class="siswa-metric-chip-lbl">Jarak Sekolah</div>
                                </div>
                                <div class="siswa-metric-chip">
                                    <div class="siswa-metric-chip-val">{{ $siswa->waktu_tempuh !== null ? $siswa->waktu_tempuh . ' mnt' : '-' }}</div>
                                    <div class="siswa-metric-chip-lbl">Waktu Tempuh</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- TAB: STATISTIK TERPADU -->
                <section id="panel-statistik" class="siswa-tab-panel {{ $statistikTabActive ? 'is-active' : '' }}" role="tabpanel" data-siswa-panel="statistik">
                    <div id="statistikDynamicRoot" data-loaded="{{ $statistikPayload !== null ? '1' : '0' }}"
                        data-endpoint="{{ $statistikEndpointUrl ?? '' }}">
                        @if ($statistikPayload !== null)
                            @include('admin.dataMaster.siswa.partials._statistik_panel', [
                                'statistikPayload' => $statistikPayload,
                                'showAdminLinks' => $showAdminLinks,
                                'statistikEndpointUrl' => $statistikEndpointUrl,
                                'statistikPdfUrl' => $statistikPdfUrl,
                                'statistikRaporUrl' => $statistikRaporUrl,
                            ])
                        @elseif ($statistikEndpointUrl)
                            <div class="text-center py-5 text-muted">
                                <i class="fa fa-spinner fa-spin fa-lg mb-2 text-warning"></i>
                                <div class="small font-weight-semibold">Memuat Statistik Terpadu siswa...</div>
                            </div>
                        @else
                            <div class="text-center py-4 text-muted small">
                                Statistik terpadu belum tersedia untuk pratinjau tanpa identitas siswa.
                            </div>
                        @endif
                    </div>
                </section>

                <!-- TAB 2: KONTAK & ALAMAT -->
                <section id="panel-kontak" class="siswa-tab-panel" role="tabpanel" data-siswa-panel="kontak">
                    <div class="siswa-grid-2">
                        <div class="siswa-subcard">
                            <div class="siswa-subcard-title">
                                <i class="fa fa-phone-alt"></i> Kontak &amp; Transportasi
                            </div>
                            <div class="siswa-kv-grid">
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Nomor HP</div>
                                    <div class="siswa-kv-value">{{ $siswa->nomor_hp ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">WhatsApp</div>
                                    <div class="siswa-kv-value">
                                        @if ($siswa->whatsapp)
                                            <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $siswa->whatsapp) }}"
                                                target="_blank" rel="noopener" class="text-success font-weight-bold text-decoration-none">
                                                <i class="fab fa-whatsapp mr-1"></i> {{ $siswa->whatsapp }}
                                            </a>
                                        @else
                                            -
                                        @endif
                                    </div>
                                </div>
                                <div class="siswa-kv-item is-full">
                                    <div class="siswa-kv-label">Email</div>
                                    <div class="siswa-kv-value">
                                        @if ($siswa->email)
                                            <a href="mailto:{{ $siswa->email }}" class="text-primary font-weight-bold text-decoration-none">
                                                {{ $siswa->email }}
                                            </a>
                                        @else
                                            -
                                        @endif
                                    </div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Tempat Tinggal</div>
                                    <div class="siswa-kv-value">{{ $siswa->tempat_tinggal ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Moda Transportasi</div>
                                    <div class="siswa-kv-value">{{ $siswa->transportasi?->nama_transportasi ?? '-' }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="siswa-subcard">
                            <div class="siswa-subcard-title">
                                <i class="pe-7s-map-marker" style="font-size: 16px;"></i> Domisili &amp; Alamat Lengkap
                            </div>
                            <div class="siswa-kv-grid">
                                <div class="siswa-kv-item is-full">
                                    <div class="siswa-kv-label">Alamat Jalan / Rumah</div>
                                    <div class="siswa-kv-value">
                                        {{ $siswa->alamat ?? '-' }}
                                        @if ($siswa->rt || $siswa->rw)
                                            (RT {{ $siswa->rt ?? '-' }} / RW {{ $siswa->rw ?? '-' }})
                                        @endif
                                    </div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Desa / Kelurahan</div>
                                    <div class="siswa-kv-value">{{ $siswa->desa ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Kecamatan</div>
                                    <div class="siswa-kv-value">{{ $siswa->kecamatan ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Kabupaten / Kota</div>
                                    <div class="siswa-kv-value">{{ $siswa->kabupaten ?? '-' }}</div>
                                </div>
                                <div class="siswa-kv-item">
                                    <div class="siswa-kv-label">Provinsi &amp; Kode Pos</div>
                                    <div class="siswa-kv-value">
                                        {{ $siswa->provinsi ?? '-' }}{{ $siswa->kode_pos ? ' • ' . $siswa->kode_pos : '' }}
                                    </div>
                                </div>
                                <div class="siswa-kv-item is-full">
                                    <div class="siswa-kv-label">Koordinat (Lintang / Bujur)</div>
                                    <div class="siswa-kv-value font-mono d-flex flex-wrap align-items-center" style="gap: 0.5rem;">
                                        <span>{{ $siswa->lintang ?? '-' }} / {{ $siswa->bujur ?? '-' }}</span>
                                        @if ($siswa->lintang && $siswa->bujur)
                                            <a href="https://maps.google.com/?q={{ $siswa->lintang }},{{ $siswa->bujur }}"
                                                target="_blank" rel="noopener" class="badge badge-info text-decoration-none">
                                                <i class="fa fa-map-pin mr-1"></i> Lihat Peta
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <!-- TAB 3: ORANG TUA & WALI -->
                <section id="panel-keluarga" class="siswa-tab-panel" role="tabpanel" data-siswa-panel="keluarga">
                    <div class="siswa-grid-3">
                        @foreach ($keluargaGroups as $peran => $group)
                            <div class="siswa-family-card {{ $group['modifier'] }}">
                                <div class="siswa-family-header">
                                    <i class="fa {{ $group['icon'] }}"></i>
                                    <span>{{ $group['title'] }}</span>
                                </div>
                                <div class="siswa-family-rows">
                                    <div class="siswa-family-row">
                                        <span class="siswa-family-row-label">Nama Lengkap</span>
                                        <span class="siswa-family-row-val">{{ $siswa->{"nama_{$peran}"} ?? '-' }}</span>
                                    </div>
                                    <div class="siswa-family-row">
                                        <span class="siswa-family-row-label">NIK</span>
                                        <span class="siswa-family-row-val font-mono">{{ $siswa->{"nik_{$peran}"} ?? '-' }}</span>
                                    </div>
                                    <div class="siswa-family-row">
                                        <span class="siswa-family-row-label">Thn/Tgl Lahir</span>
                                        <span class="siswa-family-row-val">{{ $siswa->{"lahir_{$peran}"} ?? '-' }}</span>
                                    </div>
                                    <div class="siswa-family-row">
                                        <span class="siswa-family-row-label">Pendidikan</span>
                                        <span class="siswa-family-row-val">{{ $group['jenjang'] ?? '-' }}</span>
                                    </div>
                                    <div class="siswa-family-row">
                                        <span class="siswa-family-row-label">Pekerjaan</span>
                                        <span class="siswa-family-row-val">{{ $group['pekerjaan'] ?? '-' }}</span>
                                    </div>
                                    <div class="siswa-family-row">
                                        <span class="siswa-family-row-label">Penghasilan</span>
                                        <span class="siswa-family-row-val">{{ $group['penghasilan'] ?? '-' }}</span>
                                    </div>
                                    <div class="siswa-family-row">
                                        <span class="siswa-family-row-label">Berkebutuhan Khusus</span>
                                        <span class="siswa-family-row-val">{{ $group['khusus'] ?? '-' }}</span>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>

                <!-- TAB 4: PRESTASI SISWA -->
                <section id="panel-prestasi" class="siswa-tab-panel" role="tabpanel" data-siswa-panel="prestasi">
                    <div class="d-flex flex-wrap align-items-center justify-content-between mb-3" style="gap: 0.75rem;">
                        <div>
                            <div class="font-weight-bold text-slate-800" style="font-size: 0.95rem;">
                                <i class="fa fa-trophy text-warning mr-1"></i> Riwayat Prestasi Akademik &amp; Non-Akademik
                            </div>
                            <div class="small text-muted">
                                Daftar kejuaraan, penghargaan, serta catatan prestasi individu maupun beregu yang diraih siswa.
                            </div>
                        </div>

                        @if ($showAdminLinks && Route::has('prestasi-siswa.create'))
                            <a href="{{ route('prestasi-siswa.create', ['siswa_nis' => $siswa->sqid]) }}"
                                class="btn btn-sm text-white font-weight-bold shadow-sm px-3"
                                style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px;">
                                <i class="fa fa-plus-circle mr-1"></i> Catat Prestasi Siswa Ini
                            </a>
                        @endif
                    </div>

                    @if ($prestasiList->isEmpty())
                        <div class="text-center py-4 px-3 rounded" style="background: #f8fafc; border: 1.5px dashed #cbd5e1;">
                            <i class="fa fa-trophy text-muted mb-2" style="font-size: 1.75rem;"></i>
                            <div class="font-weight-bold text-slate-700 small">Belum Ada Data Prestasi Tercatat</div>
                            <div class="text-muted" style="font-size: 0.76rem;">
                                Prestasi akademik maupun non-akademik yang diinput untuk siswa ini akan langsung tampil di sini.
                            </div>
                        </div>
                    @else
                        <div class="siswa-grid-2">
                            @foreach ($prestasiList as $itemPrestasi)
                                @php
                                    $taPrestasi = $itemPrestasi->relationLoaded('tahunAjaran') ? $itemPrestasi->tahunAjaran : null;
                                    $anggotaPrestasi = $itemPrestasi->relationLoaded('siswa') ? $itemPrestasi->siswa : collect();
                                    $rekanTim = $anggotaPrestasi
                                        ->filter(static fn ($a): bool => (string) $a->nis !== (string) $siswa->nis)
                                        ->pluck('nama_lengkap')
                                        ->filter()
                                        ->values();
                                    $fotoPrestasiUrl = $itemPrestasi->foto_url;
                                @endphp
                                <div class="siswa-subcard d-flex flex-column justify-content-between" style="background: #ffffff;">
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center justify-content-between mb-2" style="gap: 0.4rem;">
                                            <div class="d-flex flex-wrap align-items-center" style="gap: 0.35rem;">
                                                <span class="badge {{ $itemPrestasi->kategori_badge_class }} px-2 py-1">
                                                    {{ $itemPrestasi->kategori_label }}
                                                </span>
                                                <span class="badge {{ $itemPrestasi->tingkat_badge_class }} px-2 py-1">
                                                    Tingkat {{ $itemPrestasi->tingkat }}
                                                </span>
                                                <span class="badge badge-warning text-dark px-2 py-1 font-weight-bold">
                                                    <i class="fa fa-award mr-1"></i> {{ $itemPrestasi->peringkat }}
                                                </span>
                                                @if ($itemPrestasi->is_beregu)
                                                    <span class="badge badge-light border px-2 py-1 font-weight-bold">
                                                        <i class="fa fa-users text-warning mr-1"></i> Beregu ({{ $anggotaPrestasi->count() }} Siswa)
                                                    </span>
                                                @endif
                                            </div>
                                            <span class="small text-muted font-weight-600">
                                                {{ $itemPrestasi->tanggal_formatted }}
                                            </span>
                                        </div>

                                        <div class="d-flex align-items-start" style="gap: 0.85rem;">
                                            @if ($fotoPrestasiUrl)
                                                <a href="{{ $fotoPrestasiUrl }}" target="_blank" rel="noopener" class="flex-shrink-0"
                                                    title="Buka foto dokumentasi">
                                                    <img src="{{ $fotoPrestasiUrl }}" alt="{{ $itemPrestasi->nama_prestasi }}"
                                                        style="width: 64px; height: 64px; border-radius: 10px; object-fit: cover; border: 1px solid #e2e8f0;">
                                                </a>
                                            @endif
                                            <div style="min-width: 0; flex: 1;">
                                                <div class="font-weight-bold text-slate-800" style="font-size: 0.94rem;">
                                                    @if ($showAdminLinks && Route::has('prestasi-siswa.show') && $itemPrestasi->id)
                                                        <a href="{{ route('prestasi-siswa.show', $itemPrestasi) }}"
                                                            class="text-slate-800 text-decoration-none">
                                                            {{ $itemPrestasi->nama_prestasi }}
                                                        </a>
                                                    @else
                                                        {{ $itemPrestasi->nama_prestasi }}
                                                    @endif
                                                </div>
                                                <div class="small text-muted mt-1">
                                                    <i class="fa fa-building mr-1"></i> {{ $itemPrestasi->penyelenggara }}
                                                    @if ($taPrestasi)
                                                        &bull; TA {{ $taPrestasi->nama_tahun_ajaran }} (Sem {{ strtoupper($taPrestasi->semester) }})
                                                    @endif
                                                </div>
                                                @if ($rekanTim->isNotEmpty())
                                                    <div class="small text-slate-600 mt-1">
                                                        <i class="fa fa-user-friends text-warning mr-1"></i>
                                                        <strong>Rekan Tim:</strong> {{ $rekanTim->implode(', ') }}
                                                    </div>
                                                @endif
                                                @if (filled($itemPrestasi->keterangan))
                                                    <div class="mt-2 p-2 rounded small"
                                                        style="background: #f8fafc; border-left: 3px solid #ea580c; color: #475569;">
                                                        {{ $itemPrestasi->keterangan }}
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>

                                    @if ($showAdminLinks && $itemPrestasi->id)
                                        <div class="d-flex justify-content-end mt-3 pt-2 border-top" style="gap: 0.45rem;">
                                            <a href="{{ route('prestasi-siswa.show', $itemPrestasi) }}"
                                                class="btn btn-sm btn-outline-secondary py-0 px-2" style="border-radius: 6px; font-size: 0.73rem;">
                                                <i class="fa fa-eye mr-1"></i> Detail
                                            </a>
                                            <a href="{{ route('prestasi-siswa.edit', $itemPrestasi) }}"
                                                class="btn btn-sm btn-outline-primary py-0 px-2" style="border-radius: 6px; font-size: 0.73rem;">
                                                <i class="fa fa-edit mr-1"></i> Edit
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>

                <!-- Tab 5: Riwayat Mutasi & Kelulusan -->
                <section id="panel-mutasi" class="siswa-tab-panel" data-siswa-panel="mutasi">
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3" style="gap: 0.65rem;">
                        <div>
                            <h6 class="font-weight-bold mb-1" style="color: #0f172a;">
                                Jejak Status, Mutasi &amp; Kelulusan Siswa
                            </h6>
                            <p class="small text-muted mb-0">
                                Mencatat perpindahan masuk/keluar, kelulusan alumni, serta riwayat pembatalan yang teraudit.
                            </p>
                        </div>
                        @if ($showAdminLinks && \Illuminate\Support\Facades\Route::has('siswa-mutasi.index'))
                            <a href="{{ route('siswa-mutasi.index', ['search' => $siswa->nis]) }}"
                                class="btn btn-sm btn-outline-primary font-weight-bold" style="border-radius: 8px;">
                                <i class="fa fa-exchange-alt mr-1"></i> Kelola di Mutasi &amp; Kelulusan
                            </a>
                        @endif
                    </div>

                    @if ($mutasiList->isEmpty())
                        <div class="text-center py-4 px-3 border rounded" style="background: #f8fafc; border-color: #e2e8f0 !important;">
                            <i class="fa fa-history text-muted mb-2" style="font-size: 1.75rem; opacity: 0.6;"></i>
                            <div class="font-weight-bold text-slate-700">Belum Ada Catatan Mutasi / Kelulusan</div>
                            <div class="small text-muted mt-1">
                                Siswa ini belum memiliki transaksi mutasi masuk, pindah, keluar, nonaktif, atau kelulusan di ledger.
                            </div>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0" style="font-size: 0.84rem;">
                                <thead class="thead-light">
                                    <tr>
                                        <th>Tanggal Efektif</th>
                                        <th>Kategori</th>
                                        <th>Tahun Ajaran</th>
                                        <th>Kelas Asal / Tujuan</th>
                                        <th>Dokumen &amp; Keterangan</th>
                                        <th>Status Audit</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($mutasiList as $itemMutasi)
                                        @php
                                            $mutasiTa = $itemMutasi->relationLoaded('tahunAjaran') ? $itemMutasi->tahunAjaran : null;
                                            $mutasiKelasAsal = $itemMutasi->relationLoaded('kelasAsal') ? $itemMutasi->kelasAsal : null;
                                            $mutasiKelasTujuan = $itemMutasi->relationLoaded('kelasTujuan') ? $itemMutasi->kelasTujuan : null;
                                        @endphp
                                        <tr class="{{ $itemMutasi->is_dibatalkan ? 'table-secondary' : '' }}">
                                            <td class="text-nowrap font-weight-bold">
                                                {{ $itemMutasi->tanggal_efektif?->translatedFormat('d M Y') ?? '-' }}
                                            </td>
                                            <td class="text-nowrap">
                                                <span class="badge {{ $itemMutasi->kategori_badge_class }}">
                                                    {{ $itemMutasi->kategori_label }}
                                                </span>
                                                @if ($itemMutasi->unit)
                                                    <span class="badge badge-light border ml-1">{{ $itemMutasi->unit }}</span>
                                                @endif
                                                <div class="text-muted mt-1" style="font-size: 0.72rem;">
                                                    {{ $itemMutasi->status_sebelum ?? 'Baru' }} &rarr; {{ $itemMutasi->status_sesudah }}
                                                </div>
                                            </td>
                                            <td>
                                                @if ($mutasiTa)
                                                    {{ $mutasiTa->nama_tahun_ajaran }}
                                                    <div class="text-muted" style="font-size: 0.72rem;">{{ $mutasiTa->semester }}</div>
                                                @else
                                                    <span class="text-muted">-</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($mutasiKelasAsal)
                                                    <div><span class="text-muted">Asal:</span> {{ $mutasiKelasAsal->nama_kelas }}</div>
                                                @endif
                                                @if ($mutasiKelasTujuan)
                                                    <div><span class="text-muted">Tujuan:</span> {{ $mutasiKelasTujuan->nama_kelas }}</div>
                                                @endif
                                                @if (! $mutasiKelasAsal && ! $mutasiKelasTujuan)
                                                    <span class="text-muted">-</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($itemMutasi->sekolah_asal_tujuan)
                                                    <div class="font-weight-bold">{{ $itemMutasi->sekolah_asal_tujuan }}</div>
                                                @endif
                                                @if ($itemMutasi->nomor_surat)
                                                    <div class="small text-muted">No. Surat: {{ $itemMutasi->nomor_surat }}</div>
                                                @endif
                                                @if ($itemMutasi->nomor_ijazah)
                                                    <div class="small text-muted">No. Ijazah/SKL: {{ $itemMutasi->nomor_ijazah }}</div>
                                                @endif
                                                @if ($itemMutasi->alasan)
                                                    <div class="small text-dark mt-1">{{ $itemMutasi->alasan }}</div>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($itemMutasi->is_dibatalkan)
                                                    <span class="badge badge-danger">Dibatalkan</span>
                                                    <div class="small text-muted mt-1">
                                                        Oleh {{ $itemMutasi->dibatalkan_by_name ?? 'Admin' }}
                                                        ({{ $itemMutasi->dibatalkan_at?->format('d/m/Y H:i') }})
                                                    </div>
                                                    @if ($itemMutasi->alasan_batal)
                                                        <div class="small text-danger mt-1">Alasan: {{ $itemMutasi->alasan_batal }}</div>
                                                    @endif
                                                @else
                                                    <span class="badge badge-success">Aktif</span>
                                                    @if ($itemMutasi->created_by_name)
                                                        <div class="small text-muted mt-1">Oleh {{ $itemMutasi->created_by_name }}</div>
                                                    @endif
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const tabButtons = Array.from(document.querySelectorAll('[data-siswa-tab]'));
            const tabPanels = Array.from(document.querySelectorAll('[data-siswa-panel]'));
            const statRoot = document.getElementById('statistikDynamicRoot');

            if (tabButtons.length === 0 || tabPanels.length === 0) {
                return;
            }

            const fetchStatistik = (riwayatSqid, periode, syncHistory) => {
                if (!statRoot || !statRoot.dataset.endpoint) {
                    return;
                }

                const baseUrl = statRoot.dataset.endpoint;
                const params = new URLSearchParams();
                if (riwayatSqid) {
                    params.set('riwayat_anggota_id', riwayatSqid);
                }
                if (periode) {
                    params.set('periode', periode);
                }

                const query = params.toString();
                const fetchUrl = query ? `${baseUrl}?${query}` : baseUrl;

                statRoot.dataset.loading = '1';
                statRoot.style.opacity = '0.6';

                fetch(fetchUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then((res) => {
                        if (!res.ok) {
                            throw new Error('Gagal memuat data statistik siswa.');
                        }

                        return res.text();
                    })
                    .then((html) => {
                        statRoot.innerHTML = html;
                        statRoot.dataset.loaded = '1';
                        statRoot.dataset.loading = '0';
                        statRoot.style.opacity = '1';

                        if (syncHistory) {
                            const pageParams = new URLSearchParams(window.location.search);
                            pageParams.set('tab', 'statistik');
                            if (riwayatSqid) {
                                pageParams.set('riwayat_anggota_id', riwayatSqid);
                            } else {
                                pageParams.delete('riwayat_anggota_id');
                            }
                            if (periode) {
                                pageParams.set('periode', periode);
                            }
                            const nextUrl = `${window.location.pathname}?${pageParams.toString()}`;
                            window.history.replaceState({}, '', nextUrl);
                        }
                    })
                    .catch(() => {
                        statRoot.dataset.loading = '0';
                        statRoot.style.opacity = '1';
                        statRoot.innerHTML = '<div class="alert alert-danger small mb-0">Gagal memuat statistik terpadu siswa. Silakan muat ulang halaman.</div>';
                    });
            };

            const activateTab = (targetName) => {
                tabButtons.forEach((btn) => {
                    const active = btn.dataset.siswaTab === targetName;
                    btn.classList.toggle('is-active', active);
                    btn.setAttribute('aria-selected', active ? 'true' : 'false');
                });

                tabPanels.forEach((panel) => {
                    panel.classList.toggle('is-active', panel.dataset.siswaPanel === targetName);
                });

                if (targetName === 'statistik' && statRoot && statRoot.dataset.loaded !== '1' && statRoot.dataset.loading !== '1') {
                    const pageParams = new URLSearchParams(window.location.search);
                    fetchStatistik(
                        pageParams.get('riwayat_anggota_id') || '',
                        pageParams.get('periode') || '',
                        false
                    );
                }
            };

            tabButtons.forEach((btn) => {
                btn.addEventListener('click', () => {
                    activateTab(btn.dataset.siswaTab);
                });
            });

            if (statRoot) {
                statRoot.addEventListener('change', (e) => {
                    const selectEl = e.target.closest('[data-statistik-riwayat]');
                    if (!selectEl) {
                        return;
                    }
                    const wrap = statRoot.querySelector('.ss-wrap');
                    const periode = wrap?.dataset.selectedPeriode || 'semester';
                    fetchStatistik(selectEl.value, periode, true);
                });

                statRoot.addEventListener('click', (e) => {
                    const pickBtn = e.target.closest('[data-statistik-pick]');
                    if (pickBtn) {
                        const wrap = statRoot.querySelector('.ss-wrap');
                        const periode = wrap?.dataset.selectedPeriode || 'semester';
                        fetchStatistik(pickBtn.dataset.statistikPick, periode, true);
                        return;
                    }

                    const periodeBtn = e.target.closest('[data-statistik-periode]');
                    if (periodeBtn) {
                        const wrap = statRoot.querySelector('.ss-wrap');
                        const riwayat = wrap?.dataset.selectedRiwayat || '';
                        fetchStatistik(riwayat, periodeBtn.dataset.statistikPeriode, true);
                        return;
                    }

                    const raporItem = e.target.closest('.ss-rapor-item');
                    if (raporItem) {
                        const menu = raporItem.closest('.action-dropdown-menu');
                        if (menu) {
                            menu.classList.remove('is-open');
                            menu.closest('.action-dropdown')?.querySelector('.action-dropdown-toggle')?.setAttribute('aria-expanded', 'false');
                        }
                    }

                    const blockedBtn = e.target.closest('[data-rapor-blocked-reason]');
                    if (blockedBtn) {
                        e.preventDefault();
                        const reason = blockedBtn.dataset.raporBlockedReason || 'Rapor semester ini belum siap dicetak.';
                        if (typeof Swal !== 'undefined') {
                            Swal.fire({
                                icon: 'warning',
                                title: 'Rapor Belum Siap Dicetak',
                                text: reason,
                                confirmButtonColor: '#ea580c',
                            });
                        } else {
                            alert(reason);
                        }
                    }
                });
            }
        });
    </script>
@endsection
