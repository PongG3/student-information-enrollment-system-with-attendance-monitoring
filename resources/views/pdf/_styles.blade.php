{{-- The SIES Campus Portal PDF look (navy, teal, soft borders, small capital labels), shared by every PDF.
     Include it inside <style>. dompdf only: tables for layout, no flexbox. --}}
@page { margin: 28px 32px; }
body { font-family: DejaVu Sans, sans-serif; font-size: 8.6px; color: #172b4d; }
table { border-collapse: collapse; width: 100%; }
td, th { vertical-align: top; }

/* Header: brand on the left, document title and kind on the right, a teal line under it. */
.brand td { border: 0; padding: 0; vertical-align: middle; }
.mark { width: 40px; height: 40px; background: #42d6c2; border-radius: 9px; text-align: center; }
.mark img { width: 22px; height: 22px; margin-top: 9px; }
.logo img { height: 42px; }
.portal { font-size: 14px; font-weight: bold; color: #102f55; letter-spacing: .3px; }
.portal-sub { font-size: 7.4px; font-weight: bold; color: #5f6c80; letter-spacing: 1.2px; }
.school-line { font-size: 7.6px; color: #5f6c80; margin-top: 2px; }
.doc { text-align: right; }
.doc .title { font-size: 13px; font-weight: bold; color: #102f55; margin-top: 4px; }
.doc .term { font-size: 8px; color: #5f6c80; margin-top: 2px; }
.pill { display: inline-block; padding: 2px 8px; border-radius: 9px; font-size: 6.8px; font-weight: bold; letter-spacing: .6px; }
.pill-navy { background: #102f55; color: #fff; }
.pill-teal { background: #dff6f2; color: #0f766e; }
.pill-grey { background: #eef2f8; color: #5f6c80; }
.accent { height: 3px; background: #42d6c2; margin: 9px 0 10px; }

/* Cards with a small capital title, like the app's cards. */
.card { border: 1px solid #e5eaf2; border-radius: 7px; margin-bottom: 10px; }
.card-title { font-size: 7px; font-weight: bold; color: #5f6c80; letter-spacing: .9px; padding: 6px 9px; background: #f8fafd; border-bottom: 1px solid #eef2f8; text-transform: uppercase; }
.card-title .count { float: right; color: #8a97ab; letter-spacing: 0; }
.label { font-size: 6.4px; font-weight: bold; color: #8a97ab; letter-spacing: .7px; text-transform: uppercase; }
.value { font-size: 8.8px; font-weight: bold; color: #102f55; margin-top: 2px; }
.facts td { padding: 6px 9px; border-bottom: 1px solid #eef2f8; }
.facts tr:last-child td { border-bottom: 0; }

/* Lists, like table-sies: muted capital headings, light row lines. Headings repeat on every page. */
.grid thead { display: table-header-group; }
.grid tr { page-break-inside: avoid; }
.grid th { font-size: 6.4px; font-weight: bold; color: #5f6c80; letter-spacing: .6px; text-transform: uppercase; text-align: left;
    padding: 6px 6px; background: #f8fafd; border-bottom: 1px solid #e5eaf2; }
.grid td { padding: 5px 6px; border-bottom: 1px solid #eef2f8; font-size: 8px; }
.grid tr:last-child td { border-bottom: 0; }
.grid .empty { text-align: center; color: #8a97ab; padding: 14px; }
.code { font-weight: bold; color: #102f55; }
.muted { color: #5f6c80; font-size: 7.2px; }
.c { text-align: center; } .r { text-align: right; }
.totals td { background: #f8fafd; font-weight: bold; color: #102f55; border-top: 1px solid #e5eaf2; }

/* Summary tiles and sign lines. */
.tiles td { padding-right: 6px; } .tiles td:last-child { padding-right: 0; }
.tile { border: 1px solid #e5eaf2; border-radius: 7px; padding: 6px 8px; text-align: center; }
.tile .num { font-size: 13px; font-weight: bold; color: #102f55; }
.tile .lbl { font-size: 6.2px; color: #8a97ab; font-weight: bold; letter-spacing: .6px; text-transform: uppercase; }
.sign { border-top: 1px solid #102f55; text-align: center; padding-top: 3px; font-size: 7.8px; color: #5f6c80; }
.note { margin-top: 12px; padding-top: 6px; border-top: 1px solid #e5eaf2; font-size: 6.9px; color: #5f6c80; line-height: 1.5; }
