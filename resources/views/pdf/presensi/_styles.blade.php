@include('pdf.rapor._styles')
<style>
    @page {
        size: A4 landscape;
        margin: 8mm 9mm 12mm 9mm;
    }

    body {
        font-size: 7.8pt;
        line-height: 1.32;
    }

    .pr-title {
        text-align: center;
        font-size: 10.5pt;
        font-weight: bold;
        letter-spacing: 0.4px;
        color: #0f172a;
        margin: 6px 0 2px 0;
        text-transform: uppercase;
    }

    .pr-subtitle {
        text-align: center;
        font-size: 8pt;
        color: #475569;
        margin-bottom: 8px;
    }

    .pr-meta {
        width: 100%;
        border-collapse: collapse;
        background-color: #f8fafc;
        border-top: 1.2px solid #334155;
        border-bottom: 1px solid #cbd5e1;
        margin-bottom: 8px;
    }

    .pr-meta td {
        padding: 3.5px 7px;
        font-size: 7.5pt;
        vertical-align: top;
    }

    .pr-kpi {
        width: 100%;
        border-collapse: separate;
        border-spacing: 4px 0;
        margin: 0 -4px 8px -4px;
    }

    .pr-kpi td {
        background-color: #ffffff;
        border: 0.7px solid #cbd5e1;
        border-radius: 4px;
        padding: 4px 7px;
        text-align: center;
    }

    .pr-kpi-label {
        font-size: 6.4pt;
        text-transform: uppercase;
        color: #64748b;
        font-weight: bold;
    }

    .pr-kpi-val {
        font-size: 9.5pt;
        font-weight: bold;
        color: #0f172a;
        margin-top: 1px;
    }

    .pr-section-title {
        font-size: 8.5pt;
        font-weight: bold;
        color: #0f172a;
        margin: 8px 0 4px 0;
        border-left: 3px solid #ea580c;
        padding-left: 6px;
    }

    .pr-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 8px;
    }

    .pr-table th {
        background-color: #1e293b;
        color: #ffffff;
        border: 0.6px solid #334155;
        padding: 4px 4px;
        font-size: 7pt;
        font-weight: bold;
        text-align: center;
        vertical-align: middle;
    }

    .pr-table td {
        border: 0.6px solid #cbd5e1;
        padding: 3.5px 5px;
        font-size: 7.2pt;
        vertical-align: middle;
    }

    .pr-table tbody tr:nth-child(even) {
        background-color: #f8fafc;
    }

    .pr-summary-row td {
        background-color: #e2e8f0 !important;
        font-weight: bold;
        color: #0f172a;
        border-top: 1.2px solid #475569;
    }

    .pr-text-ok { color: #047857; font-weight: bold; }
    .pr-text-warn { color: #b45309; font-weight: bold; }
    .pr-text-danger { color: #b91c1c; font-weight: bold; }
    .pr-text-info { color: #0369a1; font-weight: bold; }
    .text-nowrap { white-space: nowrap; }
</style>

