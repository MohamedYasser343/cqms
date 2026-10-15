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
with c:
 supplier=c.execute("INSERT INTO suppliers(name,contact) VALUES ('مورد اختبار السعة','LOAD-ONLY')").lastrowid
 items=[]
 for i in range(1000):
  items.append(c.execute("INSERT INTO stock_items(code,name,kind,unit,price) VALUES (?,?,'both','قطعة',100)",(f'LOAD-STOCK-{i}',f'منتج اختبار السعة {i}')).lastrowid)
 for i in range(5000):
  item=items[i%len(items)]
  purchase=c.execute("INSERT INTO purchases(reference,supplier_id,supplier_name,actor_id,posted_at,currency,precision) VALUES (?,?,'مورد اختبار السعة',1,?,'EGP',2)",(f'LOAD-PUR-{i}',supplier,now)).lastrowid
  line=c.execute("INSERT INTO purchase_lines(purchase_id,item_id,name,unit,quantity,unit_price,amount) VALUES (?,?,'منتج اختبار السعة','قطعة',2000,20,40)",(purchase,item)).lastrowid
  receipt=c.execute('INSERT INTO purchase_receipts(purchase_id,line_id,quantity,amount,actor_id,posted_at) VALUES (?,?,2000,40,1,?)',(purchase,line,now)).lastrowid
  c.execute("INSERT INTO stock_movements(item_id,quantity,value,kind,source_type,source_id,actor_id,posted_at) VALUES (?,2000,40,'receipt','purchase_receipt',?,1,?)",(item,receipt,now))
  sale=c.execute("INSERT INTO product_sales(reference,customer_id,customer_name,actor_id,posted_at,currency,precision) VALUES (?,1,'Test Customer',1,?,'EGP',2)",(f'LOAD-SALE-{i}',now)).lastrowid
  sale_line=c.execute("INSERT INTO product_sale_lines(sale_id,item_id,name,unit,quantity,unit_price,amount,cost) VALUES (?,?,'منتج اختبار السعة','قطعة',1000,100,100,20)",(sale,item)).lastrowid
  c.execute("INSERT INTO stock_movements(item_id,quantity,value,kind,source_type,source_id,actor_id,posted_at) VALUES (?,-1000,-20,'sale','sale_line',?,1,?)",(item,sale_line,now))
  c.execute("INSERT INTO stock_movements(item_id,quantity,value,kind,source_type,service_line_id,reason,actor_id,posted_at) VALUES (?,-100,-2,'consumption','service',1,'Synthetic capacity fixture',1,?)",(item,now))
  for kind,doc,direction,amount in [('purchase',purchase,-1,20),('sale',sale,1,50)]:
   c.execute("INSERT INTO commerce_settlements(reference,document_type,document_id,direction,amount,method_id,external_reference,actor_id,posted_at,snapshot) VALUES (?,?,?,?,?,2,'LOAD-ONLY',1,?,'{}')",(f'LOAD-{kind}-MONEY-{i}',kind,doc,direction,amount,now))
print('Synthetic complete-scope additions: 1000 stock items, 5000 purchases/receipts, 5000 product sales, 5000 service consumptions, 10000 settlements, 15000 stock movements.')
