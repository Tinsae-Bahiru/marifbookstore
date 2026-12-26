"""Run against a freshly seeded disposable instance, never a live store."""
from os import environ
from pathlib import Path
from bs4 import BeautifulSoup
import requests

base = environ['TEST_STORE']
assert base.startswith('http://127.0.0.1:')
pw = environ['MARUF_DEMO_PASSWORD']
sample = Path('tests/The-Night-Shelf.pdf').read_bytes()

class Client:
    def __init__(self, role=None):
        self.s = requests.Session()
        if role:
            self.submit('login', 'login', email=role+'@maruf.test', password=pw)
            assert ('Customer' if role=='reader' else role.capitalize())+' dashboard' in self.html.text

    def visit(self,page):
        res = self.s.get(base+'?p='+page, timeout=6)
        assert res.status_code==200, (page,res.status_code,res.text[-1200:])
        self.html = BeautifulSoup(res.text,'html.parser')
        return self.html

    def submit(self,page,action,expected=200,error='',**data):
        html = self.visit(page)
        token = html.select_one('[name=csrf]')
        payload = dict(action=action, csrf=token['value'] if token else '')
        for f in html.select('form[method=post]'):
            if f.select_one('[name=action]')['value']==action:
                payload.update({e['name']:e.get('value','') for e in f.select('input[type=hidden]')})
                break
        payload.update(data)
        files = payload.pop('files',None)
        if action in ('checkout','receipt'):
            picture = payload.pop('image',Path('public/covers/1.jpg').read_bytes())
            files = {'receipt': ('test.jpg',picture,'image/jpeg')}
        res = self.s.post(base+'?p='+page,data=payload,files=files,timeout=6)
        self.html = BeautifulSoup(res.text,'html.parser')
        assert res.status_code==expected,(page,action,res.status_code,self.html.text)
        issue = self.html.select_one('.issue')
        assert (issue and error and error in issue.text) or (not issue and not error), (page,action,error,self.html.text)
        return self.html

    def add(self,i,n):
        self.submit('book&id='+str(i),'add',id=i,quantity=n)

    def stock(self,i):
        return int(self.visit('book&id='+str(i)).select_one('[name=quantity]')['max'])

    def save(self,table,id=0,**fields):
        return self.submit(f'manage&t={table}&edit={id}','save',table=table,id=id,**fields)

    def delete(self,table,id,**fields):
        return self.submit('manage&t='+table,'delete',table=table,id=id,**fields)

g=Client()
assert len(g.visit('home').select('.card'))==6
assert len(g.visit('catalogue&q=Maaza&language=English&min=700&max=720&category=1&stock=1').select('.card'))==1
assert len(g.visit('catalogue&language=Amharic').select('.card'))==2
assert 'The Prophet' in g.visit('catalogue&sort=low').select_one('.card').text
assert 'No matching books' in g.visit('catalogue&q=zzzzzz').text
assert 'Out of stock' in g.visit('book&id=15').text
assert 'Ethiopia' in g.visit('contact').text
assert g.s.get(base+'?p=dashboard').status_code==403
assert len(g.visit('categories').select('.categoryList a'))==8
g.submit('login','google',credential='bad',error='Invalid Google')
g.add(1,1)
assert 'Welcome back' in g.html.text
g.submit('bag','update_bag',**{'quantity[1]':2})
g.submit('bag','checkout',expected=403,error='authorized')
g.submit('register','register',full_name='Example Reader',email='demo@example.test',password=pw,role='admin',phone='+251911111111')
assert '1,560 ETB' in g.html.text
assert 'Customer dashboard' in g.visit('dashboard').text
g.submit('bag','update_bag',remove=1)
assert 'empty' in g.html.text
g.submit('dashboard','logout')
g.submit('login','login',email='demo@example.test',password='wrong',error='Incorrect')
g.submit('register','register',full_name='Reader',email='demo@example.test',password=pw,error='already exists')
print('Catalogue, guest bag, registration and authentication passed')
c=Client('customer')
a=Client('admin')
s=Client('staff')
r=Client('reader')
c.submit('home','wish',id=3)
assert 'The Beautiful Things' in c.visit('wishlist').text
assert 'The Beautiful Things' not in r.visit('wishlist').text
c=Client('customer')
assert 'The Beautiful Things' in c.visit('wishlist').text
c.submit('wishlist','wish',id=3)
assert 'The Beautiful Things' not in c.visit('wishlist').text
c.submit('dashboard&tab=profile','profile',full_name='Updated Reader',phone='+251911111111')
assert 'Updated Reader' in c.html.text
assert c.html.select_one('.account .avatar').text=='U'
photo=Path('public/covers/1.jpg').read_bytes()
c.submit('dashboard&tab=profile','photo',files={'photo':('x.jpg',b'bad')},error='Choose a JPG')
c.submit('dashboard&tab=profile','photo',files={'photo':('x.jpg',photo)})
assert c.s.get(base+'?p=avatar').content==photo
assert r.s.get(base+'?p=avatar').status_code==404
c.submit('dashboard&tab=profile','photo',remove=1)
assert c.s.get(base+'?p=avatar').status_code==404
assert a.visit('dashboard').select_one('.ring')
assert len(a.visit('dashboard&days=14').select('.bar'))==14
assert 'My library' in c.visit('dashboard&tab=library').text
upload={'pdf': ('book.pdf',sample,'application/pdf')}
c.submit('dashboard&tab=library','personal_pdf',title='Test PDF',files=upload)
myfile=c.html.select_one('.personal a')['href']
assert c.s.get(base+myfile).content==sample
assert r.s.get(base+myfile).status_code==404
c.submit('dashboard&tab=library','remove_personal')
assert c.s.get(base+myfile).status_code==404
c.submit('dashboard','book_pdf',id=1,files=upload,expected=403,error='authorized')
a.submit('pdf&id=1','book_pdf',id=1,files={'pdf':('x.pdf',b'bad')},error='valid PDF')
a.submit('pdf&id=1','book_pdf',id=1,files=upload)
assert a.s.get(base+'?p=download&id=1').content==sample
assert c.s.get(base+'?p=download&id=1').status_code==403
print('Private uploads, profile photos, PDF validation and dashboard charts passed')
assert 'My reviews' in c.visit('dashboard&tab=my_reviews').text
for u in [c,s]:
    assert u.s.get(base+'?p=manage&t=books').status_code==403
    u.submit('dashboard','save',table='users',expected=403,error='authorized')
c.submit('dashboard','order_status',id=1,status='confirmed',expected=403,error='authorized')
c.submit('dashboard','logout',csrf='fake',error='expired')
c.submit('request','request',requested_title='Missing <script>title</script>',requested_author='Anonymous',additional_details='First edition')
assert 'Missing &lt;script&gt;' in str(c.html)
assert 'Missing' not in r.visit('dashboard&tab=requests').text
s.submit('dashboard&tab=requests','request_status',id=1,status='in_progress')
assert 'In progress' in c.visit('dashboard&tab=requests').text
c.submit('book&id=1','review',id=1,rating=6,review_text='Invalid',error='whole number')
c.submit('book&id=1','review',id=1,rating=3,review_text='Moderation test')
assert 'Moderation test' not in c.html.text
review=a.visit('dashboard&tab=reviews').select_one('article')
assert 'Moderation test' in review.text
rid=review.select_one('[name=id]')['value']
for status in ['approved','rejected','delete']:
    a.submit('dashboard&tab=reviews','moderate',id=rid,status=status)
    assert ('Moderation test' in g.visit('book&id=1').text)==(status=='approved')
print('Role checks, CSRF, customer privacy, requests and review moderation passed')
c.add(1,2)
c.add(2,3)
stale={e['name']:e['value'] for e in c.visit('bag').select('[name^=quoted], [name=revision]')}
r.add(2,4)
r.submit('bag','checkout',image=b'invalid',error='valid JPG')
r.submit('bag','checkout')
assert r.stock(2)==2
c.submit('bag','checkout',error='Insufficient stock',**stale)
assert c.stock(1)==5 and c.stock(2)==2
assert 'No orders yet' in c.visit('dashboard&tab=orders').text
s.submit('dashboard&tab=orders','order_status',id=1,status='cancelled')
assert c.stock(2)==6
s.submit('dashboard&tab=orders','order_status',id=1,status='cancelled',error='cannot be changed')
assert c.stock(2)==6
c.submit('bag','checkout',error='Prices have changed',**{'quoted[2]':'0.01'})
assert c.stock(1)==5
c.submit('bag','checkout',customer_note='Call me tomorrow')
assert '3,030 ETB' in c.html.text
assert c.stock(1)==3 and c.stock(2)==3
assert 'Call me tomorrow' not in r.visit('dashboard&tab=orders').text
oid=s.visit('dashboard&tab=orders').select_one('article [name=id]')['value']
assert c.s.get(base+'?p=receipt&id='+oid).headers['Content-Type']=='image/jpeg'
assert r.s.get(base+'?p=receipt&id='+oid).status_code==403
assert a.s.get(base+'?p=receipt&id='+oid).status_code==200
s.submit('dashboard&tab=orders','order_status',id=oid,status='declined')
s.submit('dashboard&tab=orders','order_status',id=oid,status='confirmed',error='review the current receipt')
assert 'Receipt declined' in c.visit('dashboard&tab=orders').text
r.submit('dashboard&tab=orders','receipt',id=oid,error='not accepting')
c.submit('dashboard&tab=orders','receipt',id=oid)
s.submit('dashboard&tab=orders','order_status',id=oid,status='confirmed',version='stale',error='review the current receipt')
assert c.s.get(base+'?p=download&id=1').status_code==403
for step in ['confirmed','completed']:
    s.submit('dashboard&tab=orders','order_status',id=oid,status=step)
    assert c.s.get(base+'?p=download&id=1').content==sample
    assert r.s.get(base+'?p=download&id=1').status_code==403
    assert 'Download PDF' in c.visit('dashboard&tab=library').text
    assert 'PDF not uploaded' in c.html.text
a.submit('pdf&id=2','book_pdf',id=2,files=upload)
assert c.s.get(base+'?p=download&id=2').content==sample
assert r.s.get(base+'?p=download&id=2').status_code==403
assert len(c.visit('dashboard&tab=library').select('.bookLine .btn'))==2
print('Approved, completed, cancelled and retroactive PDF access passed')
s.submit('dashboard&tab=orders','order_status',id=oid,status='cancelled',error='cannot be changed')
assert c.stock(1)==3
assert '3030.00' in a.visit('dashboard&tab=reports').text
assert 'Payment approved' in c.visit('dashboard&tab=orders').text
r.add(1,1)
r.submit('bag','checkout')
current=a.visit('dashboard&tab=orders').select_one('article [name=id]')['value']
a.submit('dashboard&tab=orders','order_status',id=current,status='confirmed')
assert r.s.get(base+'?p=download&id=1').content==sample
a.submit('dashboard&tab=orders','order_status',id=current,status='cancelled')
assert r.s.get(base+'?p=download&id=1').status_code==403
assert c.s.get(base+'?p=download&id=1').content==sample
print('Order totals, stock and price rollback, cancellation idempotency, completion and reports passed')
def latest(html):
    return int(html.select_one('tbody td').text)
cat=latest(a.save('categories',category_name='Test',description='A new category'))
a.save('categories',cat,category_name='Edited',description='Changed')
data=dict(title='New Test Book',category_id=cat,author='Test author',publisher='Demo',description='Title description',price='10.50',quantity_in_stock=1,language='Chinese',is_new_arrival=1,is_bestseller=0,cover_image='covers/2.svg')
book=latest(a.save('books',**data,files=upload))
assert a.s.get(base+'?p=download&id='+str(book)).content==sample
assert 'New Test Book' in g.visit('catalogue&shelf=new').text
a.save('books',book,original_stock=9,error='Stock changed',**data)
a.save('books',book,**(data|{'price':'11.25'}))
assert '11.25 ETB' in g.visit('book&id='+str(book)).text
assert 'Demo PDF only' in g.html.text
assert a.s.get(base+'?p=download&id='+str(book)).content==sample
a.delete('categories',cat,error='in use')
a.delete('books',1,error='in use')
rec=latest(a.save('book_recommendations',book_id=book,recommendation_type='staff_pick',display_order=0,is_active=1))
assert 'New Test Book' in g.visit('catalogue&shelf=staff_pick').text
a.save('book_recommendations',rec,book_id=book,recommendation_type='staff_pick',display_order=1,is_active=0)
assert 'New Test Book' not in g.visit('catalogue&shelf=staff_pick').text
ann=latest(a.save('announcements',title='New offer',content='Special',announcement_type='offer',is_published=0))
assert 'New offer' not in g.visit('home').text
a.save('announcements',ann,title='New offer',content='Special',announcement_type='offer',is_published=1)
assert 'New offer' in g.visit('home').text
user=latest(a.save('users',full_name='New user',email='new@maruf.test',password=pw,role='customer'))
a.save('users',user,full_name='New user',email='new@maruf.test',password='',role='staff')
a.delete('users',1,error='own administrator')
for table,key in [('users',user),('announcements',ann),('book_recommendations',rec),('books',book),('categories',cat)]:
    a.delete(table,key)
print('All five administrative editors, publishing and referential integrity passed')
