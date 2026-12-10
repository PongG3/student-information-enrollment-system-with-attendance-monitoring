{{-- Printing a PDF template straight from the browser, so the paper looks exactly like the downloaded PDF.
     Include it at the end of a PDF template's <body>. It does nothing in dompdf (no $forPrint there).
     On screen the page shows as a sheet of paper with Print / Close; printing opens the browser's dialog.
     Optional: $printOrientation ('portrait' or 'landscape'). --}}
@if (! empty($forPrint))
    @php($landscape = ($printOrientation ?? 'portrait') === 'landscape')
    <style>
        @page { size: A4 {{ $landscape ? 'landscape' : 'portrait' }}; margin: 28px 32px; }
        @media screen {
            html { background: #eef2f8; }
            body {
                box-sizing: border-box; width: {{ $landscape ? 1123 : 794 }}px; min-height: {{ $landscape ? 794 : 1123 }}px;
                margin: 64px auto 32px; padding: 28px 32px; background: #fff; box-shadow: 0 6px 24px rgba(16, 47, 85, .14);
                zoom: 1.35;
            }
            .print-bar {
                position: fixed; top: 0; left: 0; right: 0; z-index: 10; display: flex; justify-content: flex-end; gap: 6px;
                padding: 8px 14px; background: #102f55; zoom: .74;
            }
            .print-bar button { font: bold 13px/1 sans-serif; padding: 8px 16px; border-radius: 8px; border: 0; cursor: pointer; }
            .print-bar .primary { background: #42d6c2; color: #102f55; }
            .print-bar .secondary { background: transparent; color: #fff; border: 1px solid rgba(255, 255, 255, .4); }
        }
        @media print { .print-bar { display: none; } }
    </style>
    <div class="print-bar">
        <button type="button" class="secondary" onclick="window.close()">Close</button>
        <button type="button" class="primary" onclick="window.print()">Print</button>
    </div>
    <script>window.addEventListener('load', function () { window.print(); });</script>
@endif
