/**
 * Minimal single-page PDF writer for invoice downloads (no PDF library in the stack).
 * Uses the built-in Helvetica font, so text is limited to Latin-1: "₹" is written as "Rs."
 * and non-Latin characters are replaced with "?".
 */
export interface PdfLine {
  text: string;
  x: number;
  y: number;
  size?: number;
  bold?: boolean;
  /** Right-align at x. */
  right?: boolean;
}

function sanitize(text: string) {
  return text
    .replace(/₹\s?/g, "Rs. ")
    .replace(/[−–—]/g, "-")
    .replace(/[’‘]/g, "'")
    .replace(/[^\x20-\x7E]/g, "?")
    .replace(/([\\()])/g, "\\$1");
}

/** Approximate Helvetica advance widths (em) for right alignment. */
function approxWidth(text: string, size: number, bold = false) {
  let em = 0;
  for (const ch of text) {
    if (/[0-9]/.test(ch)) em += 0.556;
    else if (/[.,:;' ]/.test(ch)) em += 0.278;
    else if (/[A-Z]/.test(ch)) em += 0.667;
    else if (/[mw]/.test(ch)) em += 0.833;
    else if (/[fijlrt]/.test(ch)) em += 0.3;
    else em += 0.556;
  }
  return em * size * (bold ? 1.06 : 1);
}

export function buildPdf(lines: PdfLine[], rules: { x1: number; y: number; x2: number }[] = []): Blob {
  const ops: string[] = [];
  for (const l of lines) {
    const size = l.size ?? 10;
    const t = sanitize(l.text);
    const x = l.right ? l.x - approxWidth(t, size, l.bold) : l.x;
    ops.push(`BT /${l.bold ? "F2" : "F1"} ${size} Tf ${x.toFixed(1)} ${(842 - l.y).toFixed(1)} Td (${t}) Tj ET`);
  }
  for (const r of rules) ops.push(`0.8 G 0.5 w ${r.x1} ${842 - r.y} m ${r.x2} ${842 - r.y} l S`);
  const stream = ops.join("\n");
  const objects = [
    "<< /Type /Catalog /Pages 2 0 R >>",
    "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
    "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>",
    "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
    "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>",
    `<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`,
  ];
  let out = "%PDF-1.4\n";
  const offsets: number[] = [];
  objects.forEach((o, i) => {
    offsets.push(out.length);
    out += `${i + 1} 0 obj\n${o}\nendobj\n`;
  });
  const xref = out.length;
  out += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
  for (const off of offsets) out += `${String(off).padStart(10, "0")} 00000 n \n`;
  out += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF`;
  return new Blob([out], { type: "application/pdf" });
}

export function downloadBlob(blob: Blob, filename: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}
