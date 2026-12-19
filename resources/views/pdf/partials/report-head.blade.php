{{--
    Shared styles, letterhead and footer of the financial report PDFs.
    dompdf supports most CSS 2.1 but not flexbox or grid: use tables for layout.
    "DejaVu Sans" is built into dompdf and has the peso sign.
--}}
<style>
    @page { margin: 16mm 16mm 20mm 16mm; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { font-size: 8.5pt; color: #1f2023; line-height: 1.4; }
    table { width: 100%; border-collapse: collapse; }
    .muted { color: #6b6b6b; }
    .small { font-size: 7.5pt; }
    .right { text-align: right; white-space: nowrap; }
    .bold { font-weight: bold; }
    .letterhead td { vertical-align: top; }
    .letterhead { border-bottom: 2.5px solid #c9a013; margin-bottom: 4px; }
    .letterhead .brand { font-size: 15pt; font-weight: bold; }
    .letterhead .brand span { color: #c9a013; }
    .letterhead .title { font-size: 13pt; font-weight: bold; }
    h2 { font-size: 8.5pt; color: #8b6914; text-transform: uppercase; letter-spacing: .6px; margin: 16px 0 5px; }
    .data th { background: #f1f1f1; border-bottom: 1px solid #888; font-size: 7.5pt; text-align: left; padding: 4px 5px; }
    .data td { border-bottom: 1px solid #e6e6e6; padding: 4px 5px; vertical-align: top; }
    .data tr.group td { background: #f6f6f6; font-weight: bold; border-bottom: none; }
    .data tr.total td { border-top: 1.5px solid #1f2023; border-bottom: none; font-weight: bold; }
    .data .indent { padding-left: 16px; }
    .footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 6.5pt; color: #6b6b6b; border-top: 1px solid #ccc; padding-top: 3px; }
</style>
