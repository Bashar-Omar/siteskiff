"""Use the synthetic database.php fixture, never a live site export."""
from io import BytesIO
from pathlib import Path
from database import verify

data = Path("fixture.ssdb").read_bytes()
result = verify(BytesIO(data))
if (result["tables"], result["rows"]) != (2, 605):
    raise AssertionError("Unexpected fixture counts")
for invalid in (
    data[:-1], data + b"\n", data[:len(data)//2],
    data.replace(b'"row"', b'"bad"', 1),
    data.replace(b'"UTC"', b'"GMT"', 1),
    data.replace(b':603,', b':604,'),
    data.replace(b'"AP8="', b'"AA8="', 1),
    data.replace(b'"AP8="', b'"!A8="', 1),
    data.replace(b'"type":"row"', b'"type":"row","type":"row"', 1),
):
    try:
        verify(BytesIO(invalid))
    except ValueError:
        continue
    raise AssertionError("Malformed fixture accepted")
print("PASS SSDB1 framing, lengths, structure, counts and checksum")
