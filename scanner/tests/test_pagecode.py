from tickly_scanner.pagecode import PageCode, content, parse


def test_known_vector_matches_php():
    # Même vecteur que tests/Unit/Print/PageCodeTest.php
    assert content(42, 1234, 12, 3) == "TK1:E42:C12:P3:B47C33"
    assert parse("TK1:E42:C12:P3:B47C33", 1234) == PageCode(42, 12, 3)


def test_rejects_foreign_or_damaged_codes():
    assert parse("TK1:E42:C12:P3:B47C33", 1) is None
    assert parse("TK1:E42:C12:P4:B47C33", 1234) is None
    assert parse("TK2:E42:C12:P3:B47C33", 1234) is None
    assert parse("", 1234) is None
