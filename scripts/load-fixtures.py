import sqlite3,sys,datetime
path=sys.argv[1]
if 'cqms-e2e' not in path: raise SystemExit('Only the isolated test database is allowed.')
c=sqlite3.connect(path);c.execute('PRAGMA foreign_keys=ON');c.execute('PRAGMA busy_timeout=5000')
now=datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%d %H:%M:%S')
with c:
 for i in range(10000):
  o=c.execute("INSERT INTO orders(reference,customer_id,lifecycle,policy,currency,precision,revision,created_by,created_at,issued_at) VALUES (?,1,'issued','flexible','EGP',2,1,1,?,?)",(f'LOAD-{i:05}',now,now)).lastrowid
  for j in range(3):
   l=c.execute("INSERT INTO order_lines(order_id,service_id,sequence,code,name,quoted,state,employee_id,started_at,completed_at,completed_by) VALUES (?,1,?,'A','خدمة اختبار تحميل',100,'completed',5,?,?,5)",(o,j+1,now,now)).lastrowid
   if j<2:
    p=c.execute("INSERT INTO payments(reference,order_id,method_id,amount,external_reference,actor_id,posted_at,request_key) VALUES (?, ?,2,100,'LOAD-MANUAL',1,?,?)",(f'LOAD-PAY-{i}-{j}',o,now,f'load-idempotency-{i}-{j}')).lastrowid
    c.execute('INSERT INTO payment_allocations(payment_id,line_id,amount) VALUES (?,?,100)',(p,l))
print('Created 10000 orders, 30000 lines, 20000 payments with reconciled allocations.')
