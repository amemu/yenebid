import html
import os
import re
import zipfile

src = r"c:\Users\USER\Downloads\5Santim – Auction Terms and Conditions.docx"
out_dir = os.path.dirname(__file__)
out_path = os.path.join(out_dir, "terms.html")

with zipfile.ZipFile(src) as z:
    xml = z.read("word/document.xml").decode("utf-8")

text = re.sub(r"</w:p>", "\n", xml)
text = re.sub(r"<[^>]+>", "", text)
text = html.unescape(text).replace("\u00a0", " ").replace("\ufffd", "-")

lines = []
for ln in text.splitlines():
    ln = ln.strip()
    if not ln:
        continue
    if ln.startswith("Drafting note"):
        break
    lines.append(ln)

parts = ['<article class="cms-prose">']
for ln in lines:
    escaped = html.escape(ln)
    if re.match(r"^\d+\.\s+\S", ln) and not re.match(r"^\d+\.\d+", ln):
        parts.append(f"<h2>{escaped}</h2>")
    elif ln.startswith("Participant acknowledgement"):
        parts.append(f'<p class="font-semibold">{escaped}</p>')
    else:
        parts.append(f"<p>{escaped}</p>")
parts.append("</article>")

with open(out_path, "w", encoding="utf-8") as f:
    f.write("\n".join(parts))

print(f"wrote {out_path} ({os.path.getsize(out_path)} bytes, {len(lines)} lines)")
