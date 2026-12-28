"""Validate a trusted SiteSkiff database export without executing any SQL."""
import argparse
import base64
import hashlib
import json
import re

LIMIT = 16 * 1024 * 1024


def require(condition):
    if not condition:
        raise ValueError("invalid SSDB1 record")


def unique(pairs):
    record = dict(pairs)
    require(len(record) == len(pairs))
    return record


def binary(value):
    require(isinstance(value, str))
    return base64.b64decode(value, validate=True)


def names(items):
    return (isinstance(items, list) and all(isinstance(x, str) and x for x in items)
            and len(items) == len(set(items)))


def verify(stream, details=False):
    digest = hashlib.sha256()
    tables = None
    counts = {}
    current = None
    while True:
        line = stream.readline(LIMIT + 1)
        require(line.endswith(b"\n") and len(line) <= LIMIT)
        record = json.loads(line.decode("utf8"), object_pairs_hook=unique)
        require(isinstance(record, dict))
        kind = record["type"]
        if tables is None:
            require(kind == "header" and record["format"] == "ssdb/1")
            require(record["consistency"] == "innodb-snapshot" and record["timezone"] == "UTC")
            prefix = record["prefix"]
            tables = record["tables"]
            require(names(tables) and tables and re.fullmatch("[A-Za-z0-9_]+", prefix))
            require(all(t.startswith(prefix) and re.fullmatch("[A-Za-z0-9_]+", t[len(prefix):])
                        for t in tables))
        elif kind == "table":
            current = record["name"]
            require(len(counts) < len(tables) and current == tables[len(counts)])
            require(record["method"] in ("keyset", "stream") and binary(record["ddl_base64"]))
            columns = record["columns"]
            require(isinstance(columns, list) and columns)
            labels = [c["name"] for c in columns]
            require(names(labels) and names(record["primary"]) and set(record["primary"]) <= set(labels))
            require(record["method"] != "keyset" or record["primary"])
            require(all(type(c["nullable"]) is bool and isinstance(c["sql_type"], str)
                        and c["sql_type"] for c in columns))
            counts[current] = 0
        elif kind == "row":
            values = record["values"]
            require(current and isinstance(values, list) and len(values) == len(columns))
            size = 0
            for cell, column in zip(values, columns):
                if cell is None:
                    require(column["nullable"])
                else:
                    size += len(binary(cell))
            require(size <= 11 * 1024 * 1024)
            counts[current] += 1
        elif kind == "end":
            require(list(counts) == tables and counts == record["rows"])
            require(all(type(n) is int for n in record["rows"].values()))
            require(record["sha256"] == digest.hexdigest() and not stream.read(1))
            if details:
                return counts, digest.hexdigest()
            return {"tables": len(counts), "rows": sum(counts.values()), "sha256": digest.hexdigest()}
        else:
            raise ValueError("unknown record")
        digest.update(line)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("file")
    try:
        with open(parser.parse_args().file, "rb") as source:
            print(json.dumps(verify(source)))
    except (OSError, KeyError, TypeError, ValueError, RecursionError, OverflowError):
        parser.exit(1, "Unreadable, incomplete or invalid SSDB1 file. Do not use this export.\n")
