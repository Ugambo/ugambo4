{{-- Styles of the portrait ID card, shared by the PDF and the preview on screen. Colours are checked settings (#RRGGBB). --}}
@php $p = $design['primary']; $k = $design['dark']; @endphp
.idc { width: 54mm; height: 85.6mm; position: relative; overflow: hidden; box-sizing: border-box; background: #fff; color: #0f172a; font-family: "DejaVu Sans Condensed", "DejaVu Sans", Arial, sans-serif; line-height: 1.15; }
.idc * { box-sizing: border-box; }
.idc .abs { position: absolute; }
.idc .band { position: absolute; left: 0; width: 54mm; display: block; }
.idc .logo { position: absolute; left: 2.6mm; top: 3.4mm; width: 10mm; height: 10mm; background: #fff; border-radius: 5mm; padding: 0.6mm; }
.idc .logo img { width: 8.8mm; height: 8.8mm; display: block; }
.idc .head { position: absolute; left: 14.2mm; top: 3mm; right: 11.5mm; color: #fff; }
.idc .head .k1 { font-size: 3.3pt; font-weight: bold; letter-spacing: 0.35pt; color: #d5e6f8; }
.idc .head .org { font-size: 5.1pt; font-weight: bold; text-transform: uppercase; line-height: 1.08; margin-top: 0.4mm; }
.idc .head .sub { font-size: 3.6pt; color: #e2eefa; margin-top: 0.4mm; }
.idc .pill { position: absolute; right: 1.8mm; top: 6.2mm; border: 0.5pt solid #fff; border-radius: 2.2mm; color: #fff; font-size: 3.2pt; font-weight: bold; letter-spacing: 0.25pt; padding: 0.7mm 1.4mm; background: {{ $p }}; }
.idc .photo { position: absolute; left: 17.5mm; top: 20.6mm; width: 19mm; height: 22.6mm; border: 0.5pt solid #c9d8ea; border-radius: 1.6mm; padding: 0.6mm; background: #fff; }
.idc .photo img.pic { width: 17.7mm; height: 21.3mm; display: block; border-radius: 1.1mm; }
.idc .photo .ini { position: absolute; left: 0.6mm; top: 0.6mm; width: 17.7mm; height: 21.3mm; }
.idc .photo .ini img { width: 17.7mm; height: 21.3mm; display: block; border-radius: 1.1mm; }
.idc .photo .ini span { position: absolute; left: 0; right: 0; top: 7mm; text-align: center; color: #fff; font-size: 14pt; font-weight: bold; }
.idc .mid { position: absolute; left: 2.6mm; right: 2.6mm; top: 44.2mm; text-align: center; }
.idc .name { font-size: 6.6pt; font-weight: bold; color: {{ $k }}; text-transform: uppercase; line-height: 1.08; }
.idc .role { font-size: 4.2pt; color: #64748b; font-weight: bold; margin-top: 0.6mm; }
.idc .sid { background: #eaf3fb; border-radius: 1mm; margin-top: 1mm; padding: 0.8mm 1mm; font-size: 3.2pt; font-weight: bold; color: #475569; letter-spacing: 0.25pt; }
.idc .sid strong { font-family: "DejaVu Sans Mono", monospace; font-size: 5.2pt; color: {{ $k }}; letter-spacing: 0.2pt; margin-left: 1mm; }
.idc table.facts { width: 100%; border-collapse: collapse; margin-top: 0.8mm; table-layout: fixed; }
.idc table.facts td { border-top: 0.35pt solid #e2e8f0; padding: 0.6mm 0; vertical-align: middle; }
.idc table.facts td.l { width: 15.5mm; text-align: left; font-size: 3.1pt; font-weight: bold; color: #64748b; text-transform: uppercase; letter-spacing: 0.15pt; }
.idc table.facts td.v { text-align: right; font-size: 3.8pt; line-height: 1.1; font-weight: bold; color: #0f172a; }
.idc table.facts td.v.small { font-size: 3.3pt; }
.idc .foot-l { position: absolute; left: 2.6mm; top: 79.4mm; color: #fff; }
.idc .foot-l strong { display: block; font-size: 3.7pt; letter-spacing: 0.2pt; }
.idc .foot-l span { display: block; font-size: 3.1pt; color: #d5e6f8; margin-top: 0.4mm; }
.idc .foot-r { position: absolute; right: 2.6mm; top: 79mm; color: #fff; text-align: right; }
.idc .foot-r span { display: block; font-size: 2.9pt; font-weight: bold; letter-spacing: 0.25pt; color: #d5e6f8; }
.idc .foot-r strong { display: block; font-family: "DejaVu Sans Mono", monospace; font-size: 4.6pt; margin-top: 0.3mm; }
.idc .sect { position: absolute; left: 2.6mm; right: 2.6mm; }
.idc .sect h4 { margin: 0; font-size: 3.7pt; font-weight: bold; color: {{ $k }}; text-transform: uppercase; letter-spacing: 0.2pt; }
.idc .sect p { margin: 0.6mm 0 0; font-size: 3.6pt; color: #475569; line-height: 1.3; }
.idc .sect table { width: 100%; border-collapse: collapse; margin-top: 0.6mm; table-layout: fixed; }
.idc .sect td { font-size: 3.4pt; padding: 0.45mm 0; color: #64748b; vertical-align: top; }
.idc .sect td.v { text-align: right; font-weight: bold; color: #0f172a; }
.idc .rule { position: absolute; left: 2.6mm; right: 2.6mm; border-top: 0.35pt solid #e2e8f0; }
.idc .qrbox { position: absolute; left: 2.6mm; right: 2.6mm; top: 45.2mm; height: 16.6mm; border: 0.4pt solid #d6e2ef; border-radius: 1.6mm; }
.idc .qrbox img { position: absolute; left: 1.3mm; top: 1.3mm; width: 14mm; height: 14mm; }
.idc .qrbox .t { position: absolute; left: 17.4mm; right: 1.5mm; top: 3.2mm; }
.idc .qrbox .t strong { display: block; font-size: 3.6pt; color: {{ $k }}; letter-spacing: 0.2pt; }
.idc .qrbox .t .code { display: block; font-family: "DejaVu Sans Mono", monospace; font-size: 4.6pt; font-weight: bold; margin-top: 0.8mm; color: #0f172a; }
.idc .qrbox .t span { display: block; font-size: 3.2pt; color: #64748b; margin-top: 0.8mm; }
.idc .addr { position: absolute; left: 2.6mm; right: 2.6mm; top: 64.3mm; color: #fff; font-size: 3.5pt; font-weight: bold; line-height: 1.25; }
.idc .addr-rule { position: absolute; left: 2.6mm; right: 2.6mm; top: 72.2mm; border-top: 0.35pt solid #8fb6e0; }
.idc .sig { position: absolute; left: 2.6mm; top: 73.6mm; width: 19mm; height: 9.6mm; }
.idc .sig .box { background: #fff; border-radius: 1mm; width: 19mm; height: 9.6mm; padding: 0.6mm; text-align: center; }
.idc .sig .box img { max-width: 17.8mm; max-height: 8.4mm; }
.idc .sig em { display: block; color: #d5e6f8; font-size: 3.2pt; margin-top: 3.4mm; }
.idc .signer { position: absolute; left: 23.4mm; right: 2.6mm; top: 75mm; color: #fff; }
.idc .signer strong { display: block; font-size: 4.2pt; text-transform: uppercase; line-height: 1.1; }
.idc .signer span { display: block; font-size: 3.3pt; font-weight: bold; text-transform: uppercase; margin-top: 0.4mm; }
.idc .signer small { display: block; font-size: 2.8pt; color: #d5e6f8; letter-spacing: 0.2pt; margin-top: 0.3mm; }
