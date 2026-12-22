"""Build the standalone distribution from an explicit list of files."""
import hashlib
from pathlib import Path
import sys
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

root = Path(__file__).resolve().parents[1]
output = Path(sys.argv[1]) if len(sys.argv) > 1 else root / "dist"
output.mkdir(parents=True, exist_ok=True)
name = "cicada-1.0.0"
archive = output / (name + ".zip")
files = {
    "Cicada.php": "native/Cicada.php",
    "CicadaTemplate.php": "native/CicadaTemplate.php",
    "CicadaCompiler.php": "native/CicadaCompiler.php",
    "cicada": "native/cicada",
    "public/index.php": "native/public/index.php",
    "examples/templates.php": "native/examples/templates.php",
    "examples/views/hello.php": "native/examples/views/hello.php",
    "examples/compiled.php": "native/examples/compiled.php",
    "examples/routes.php": "native/examples/routes.php",
    "README.md": "native/README.md",
    **{f: f for f in ("LICENSE", "NOTICE", "CHANGELOG.md", "SECURITY.md", "THREAT_MODEL.md", "SUPPORT.md")},
}

with ZipFile(archive, "w") as bundle:
    for dest, source in sorted(files.items()):
        data = (root / source).read_bytes()
        if dest == "README.md":
            guide, boundary, _ = data.partition(b"\n## Verify\n")
            if not boundary:
                raise ValueError("Missing end of the user guide")
            data = guide
        entry = ZipInfo(f"{name}/{dest}")
        entry.create_system = 3
        entry.external_attr = (0o100755 if dest == "cicada" else 0o100644) << 16
        bundle.writestr(entry, data, compress_type=ZIP_DEFLATED)

digest = hashlib.sha256(archive.read_bytes()).hexdigest()
(output / "SHA256SUMS").write_text(f"{digest}  {archive.name}\n")
print(digest, archive)
