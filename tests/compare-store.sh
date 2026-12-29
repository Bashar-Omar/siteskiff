test "$GITHUB_ACTIONS" = true
destination siteskiff orders capture --offline --file="$private/after.json"
destination siteskiff orders compare --before="$private/before.json" --after="$private/after.json" >"$private/result.json"
python3 - "$private" <<'PY'
import sys,json,pathlib
root=pathlib.Path(sys.argv[1])
data=json.loads((root/'before.json').read_text())
assert len(data['orders'])==len(data['stock'])==1
order=next(iter(data['orders'].values()))
assert len(order['refunds'])==1 and float(order['refunded'])==25 and float(order['total'])==250
assert order['gateway']=='cod' and len(order['items'])==1
assert next(iter(data['stock'].values()))['quantity']==15
assert json.loads((root/'result.json').read_text())['matches']
print('Store clone verified, including refund, stock, items and payment method')
PY
destination siteskiff elementor rebuild --offline
destination eval-file "$PWD/tests/extensions.php"
