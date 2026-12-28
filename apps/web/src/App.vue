<script setup lang="ts">
import {computed,onMounted,ref} from 'vue'
import {Activity,ArrowUpRight,Bell,Building2,Check,ChevronDown,LayoutDashboard,LogOut,MapPin,Plus,Settings2,ShieldCheck,ShoppingBag,Store,Users,Warehouse,X,LockKeyhole,Mail,UserCheck,Search,Package,History,AlertTriangle} from 'lucide-vue-next'
import {api,csrf} from './lib/api'

type Branch={id:number;name:string;code:string;city?:string|null;country_code:string;is_active:boolean}
type Business={id:number;name:string;legal_name?:string|null;email?:string|null;phone?:string|null;timezone:string;currency:string;country_code:string}
type User={id:number;name:string;email:string;role:string;business:Business;branches:Branch[]}
type StaffMember={id:number;name:string;email:string;role:string;is_active:boolean;branches:Branch[]}
type Invitation={id:number;name:string;email:string;role:string;branch_id:number|null;expires_at:string}
type PermissionCell={label:string;allowed:boolean;custom:boolean}
type PermissionMatrix=Record<string,Record<string,PermissionCell>>
type Product={id:number;name:string;sku:string;barcode:string|null;category:string|null;description:string|null;price:string;cost_price:string;tax_rate:string;track_inventory:boolean;is_active:boolean;inventory_levels?:{id:number;branch_id:number;quantity:string;reorder_level:string}[]}
type InventoryRow={id:number;branch_id:number;product_id:number;quantity:string;reorder_level:string;product:Product;branch:Branch}
type StockMovement={id:number;movement_type:string;quantity_change:string;quantity_after:string;reason:string|null;created_at:string;product:Product;branch:Branch;user?:{id:number;name:string}}\ntype OrderItem={id:number;product_name:string;sku:string;quantity:string;unit_price:string;tax_rate:string;line_subtotal:string;discount_amount:string;tax_amount:string;line_total:string}\ntype Order={id:number;order_number:string;status:string;payment_status:string;currency:string;subtotal:string;discount_total:string;tax_total:string;total:string;created_at:string;notes:string|null;items:OrderItem[];branch?:{id:number;name:string;code:string};user?:{id:number;name:string}}

const user=ref<User|null>(null),business=ref<Business|null>(null),branches=ref<Branch[]>([])
const loading=ref(true),busy=ref(false),mode=ref<'login'|'register'|'accept'|'forgot'|'reset'>('login'),active=ref('Overview'),error=ref(''),notice=ref(''),showBranch=ref(false)
const login=ref({email:'',password:''}),reg=ref({name:'',email:'',password:'',password_confirmation:'',business_name:'',country_code:'GB',currency:'GBP'})
const branch=ref({name:'',code:'',city:'',country_code:'GB',timezone:'Europe/London'})
const settings=ref({name:'',legal_name:'',email:'',phone:'',timezone:'Europe/London',currency:'GBP',country_code:'GB'})
const acceptForm=ref({token:'',password:'',password_confirmation:''})
const forgotEmail=ref('')
const resetForm=ref({token:'',email:'',password:'',password_confirmation:''})
const authEmail=computed({get:()=>mode.value==='register'?reg.value.email:login.value.email,set:(v:string)=>{if(mode.value==='register')reg.value.email=v;else login.value.email=v}})
const authPassword=computed({get:()=>mode.value==='register'?reg.value.password:login.value.password,set:(v:string)=>{if(mode.value==='register')reg.value.password=v;else login.value.password=v}})
const greeting=computed(()=>new Date().getHours()<12?'Good morning':new Date().getHours()<18?'Good afternoon':'Good evening')
const staff=ref<StaffMember[]>([]),invitations=ref<Invitation[]>([]),showInvite=ref(false)
const inviteForm=ref({name:'',email:'',role:'staff',branch_id:''})
const permissions=ref<Record<string,boolean>>({}),permissionMatrix=ref<PermissionMatrix>({}),permissionRoles=['admin','manager','cashier','staff'],selectedRole=ref('manager'),permissionEditable=ref(false)
const products=ref<Product[]>([]),inventory=ref<InventoryRow[]>([]),movements=ref<StockMovement[]>([])\nconst orders=ref<Order[]>([]),selectedOrder=ref<Order|null>(null)
const productSearch=ref(''),inventoryBranch=ref(''),lowStockOnly=ref(false),showProductForm=ref(false),editingProduct=ref<Product|null>(null)
const productForm=ref({name:'',sku:'',barcode:'',category:'',description:'',price:'0.00',cost_price:'0.00',tax_rate:'0',track_inventory:true,is_active:true})
const stockForm=ref({branch_id:'',product_id:'',quantity_change:'',reorder_level:'',reason:''})
type BasketLine={product:Product;quantity:number}
const basket=ref<BasketLine[]>([]),posSearch=ref(''),posBranch=ref(''),discountType=ref<'amount'|'percent'>('amount'),discountValue=ref('0'),posCategory=ref('All'),checkoutKey=ref('')
const basketSubtotal=computed(()=>basket.value.reduce((sum,line)=>sum+Number(line.product.price)*line.quantity,0))
const basketDiscount=computed(()=>Math.min(basketSubtotal.value,Math.max(0,discountType.value==='percent'?basketSubtotal.value*Math.min(100,Number(discountValue.value)||0)/100:(Number(discountValue.value)||0))))
const basketTax=computed(()=>basket.value.reduce((sum,line)=>{const gross=Number(line.product.price)*line.quantity;const share=basketSubtotal.value?gross/basketSubtotal.value:0;return sum+Math.max(0,gross-basketDiscount.value*share)*Number(line.product.tax_rate||0)/100},0))
const basketTotal=computed(()=>Math.max(0,basketSubtotal.value-basketDiscount.value)+basketTax.value)
const posCategories=computed(()=>['All',...new Set(products.value.map(p=>p.category||'Uncategorised'))])
const posProducts=computed(()=>products.value.filter(p=>p.is_active&&(!posSearch.value||[p.name,p.sku,p.barcode||''].some(v=>v.toLowerCase().includes(posSearch.value.toLowerCase())))&&(posCategory.value==='All'||(p.category||'Uncategorised')===posCategory.value)))
function addToBasket(product:Product){if(!checkoutKey.value)checkoutKey.value=crypto.randomUUID();const line=basket.value.find(item=>item.product.id===product.id);if(line)line.quantity++;else basket.value.push({product,quantity:1})}
function changeBasketQuantity(id:number,delta:number){const line=basket.value.find(item=>item.product.id===id);if(line)line.quantity=Math.max(1,line.quantity+delta)}
function setBasketQuantity(id:number,value:string){const line=basket.value.find(item=>item.product.id===id);if(line)line.quantity=Math.max(1,Math.floor(Number(value)||1))}
function removeBasketLine(id:number){basket.value=basket.value.filter(line=>line.product.id!==id)}
function clearBasket(){basket.value=[];discountValue.value='0';discountType.value='amount'}
async function beginPayment(){
 if(!basket.value.length||!posBranch.value||busy.value)return
 if(!checkoutKey.value)checkoutKey.value=crypto.randomUUID()
 busy.value=true;error.value='';notice.value=''
 try{
  const result=await api<{order:Order;replayed:boolean}>('/api/v1/sales',{
   method:'POST',
   body:JSON.stringify({
    branch_id:Number(posBranch.value),
    idempotency_key:checkoutKey.value,
    discount_type:discountType.value,
    discount_value:Number(discountValue.value)||0,
    items:basket.value.map(line=>({product_id:line.product.id,quantity:line.quantity}))
   })
  })
  clearBasket();checkoutKey.value=''
  selectedOrder.value=result.order;active.value='Sales';await loadOrders()
  notice.value='Sale '+result.order.order_number+' recorded. Print the receipt below. Payment remains pending until a payment method is connected.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to record this sale.'}
 finally{busy.value=false}
}

const currencySymbol=computed(()=>({GBP:'£',USD:'$',EUR:'€',AUD:'A$',CAD:'C$'}[business.value?.currency||'GBP']||'£'))
const nav=[
 {label:'Overview',icon:LayoutDashboard},{label:'Point of sale',icon:ShoppingBag},{label:'Products',icon:Warehouse},{label:'Inventory',icon:Warehouse},{label:'Sales',icon:History},{label:'Customers',icon:Users,soon:true},{label:'Branches',icon:Store},{label:'Staff',icon:Users,permission:'staff.view'},{label:'Payments',icon:ShoppingBag,soon:true},{label:'Permissions',icon:LockKeyhole,ownerOnly:true},{label:'Settings',icon:Settings2,permission:'settings.manage'}
]
const visibleManage=computed(()=>nav.slice(5,9).filter(n=>!n.permission||can(n.permission)))
const visibleSystem=computed(()=>nav.slice(9).filter(n=>(!n.ownerOnly||user.value?.role==='owner')&&(!n.permission||can(n.permission))))
function can(key:string){return !!permissions.value[key]}
function canManageMember(member:StaffMember){
 const rank:Record<string,number>={staff:1,cashier:2,manager:3,admin:4,owner:5}
 return can('staff.manage')&&member.id!==user.value?.id&&(rank[member.role]||5)<(rank[user.value?.role||'staff']||0)
}
async function loadBranches(){const r=await api<{branches:Branch[]}>('/api/v1/branches');branches.value=r.branches}
async function loadStaff(){const r=await api<{staff:StaffMember[];invitations:Invitation[]}>('/api/v1/staff');staff.value=r.staff;invitations.value=r.invitations}
async function loadPermissions(){
 const mine=await api<{permissions:Record<string,boolean>}>('/api/v1/permissions/me')
 permissions.value=mine.permissions
 if(user.value&&['owner','admin'].includes(user.value.role)){
  const data=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions')
  permissionMatrix.value=data.matrix;permissionEditable.value=data.editable
 }
 if(can('staff.view'))await loadStaff()
}
async function refresh(){
 try{
  const r=await api<{user:User}>('/api/v1/me');user.value=r.user;business.value=r.user.business
  settings.value={name:r.user.business.name,legal_name:r.user.business.legal_name||'',email:r.user.business.email||'',phone:r.user.business.phone||'',timezone:r.user.business.timezone,currency:r.user.business.currency,country_code:r.user.business.country_code}
  await loadBranches();await loadPermissions()
 }catch{user.value=null}
 finally{loading.value=false}
}
async function authenticate(){
 busy.value=true;error.value='';notice.value=''
 try{
  await csrf()
  if(mode.value==='register')await api('/api/v1/register',{method:'POST',body:JSON.stringify(reg.value)})
  else await api('/api/v1/login',{method:'POST',body:JSON.stringify(login.value)})
  await refresh();notice.value='Your Paydock workspace is ready.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to sign in.'}
 finally{busy.value=false}
}
async function signout(){
 busy.value=true
 try{await api('/api/v1/logout',{method:'POST'});user.value=null;mode.value='login';permissions.value={};staff.value=[]}
 catch(e){error.value=e instanceof Error?e.message:'Unable to sign out.'}
 finally{busy.value=false}
}
async function saveSettings(){
 busy.value=true;error.value=''
 try{const r=await api<{business:Business}>('/api/v1/business',{method:'PUT',body:JSON.stringify(settings.value)});business.value=r.business;notice.value='Business details saved.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to save.'}
 finally{busy.value=false}
}
async function addBranch(){
 busy.value=true;error.value=''
 try{await api('/api/v1/branches',{method:'POST',body:JSON.stringify(branch.value)});await loadBranches();showBranch.value=false;branch.value={name:'',code:'',city:'',country_code:business.value?.country_code||'GB',timezone:business.value?.timezone||'Europe/London'};notice.value='Branch created.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to create branch.'}
 finally{busy.value=false}
}
async function inviteStaff(){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/invitations',{method:'POST',body:JSON.stringify({...inviteForm.value,branch_id:inviteForm.value.branch_id||null})});await loadStaff();showInvite.value=false;inviteForm.value={name:'',email:'',role:'staff',branch_id:''};notice.value='Invitation sent. Ask the recipient to check their inbox.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to send invitation.'}
 finally{busy.value=false}
}
async function updateStaff(member:StaffMember,patch:Record<string,unknown>){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/'+member.id,{method:'PATCH',body:JSON.stringify(patch)});await loadStaff();notice.value='Staff access updated.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to update staff access.'}
 finally{busy.value=false}
}
async function revokeInvitation(inv:Invitation){
 if(!window.confirm('Revoke the invitation for '+inv.email+'?'))return
 busy.value=true
 try{await api('/api/v1/staff/invitations/'+inv.id,{method:'DELETE'});await loadStaff();notice.value='Invitation revoked.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to revoke invitation.'}
 finally{busy.value=false}
}
async function loadPermissionMatrix(){
 try{const r=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions');permissionMatrix.value=r.matrix;permissionEditable.value=r.editable}
 catch(e){error.value=e instanceof Error?e.message:'Unable to load permissions.'}
}
async function saveRolePermissions(){
 if(!permissionEditable.value)return
 busy.value=true;error.value=''
 try{
  const selected=permissionMatrix.value[selectedRole.value]||{}
  const data=Object.fromEntries(Object.entries(selected).map(([key,value])=>[key,value.allowed]))
  const r=await api<{matrix:PermissionMatrix}>('/api/v1/permissions',{method:'PUT',body:JSON.stringify({role:selectedRole.value,permissions:data})})
  permissionMatrix.value=r.matrix;notice.value='Permissions saved for '+selectedRole.value+'.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to save permissions.'}
 finally{busy.value=false}
}
async function loadProducts(){
 const r=await api<{products:{data:Product[]}}>('/api/v1/products?search='+encodeURIComponent(productSearch.value))
 products.value=r.products.data
}
async function loadInventory(){
 const params=new URLSearchParams()
 if(inventoryBranch.value)params.set('branch_id',inventoryBranch.value)
 if(lowStockOnly.value)params.set('low_stock','1')
 const r=await api<{inventory:{data:InventoryRow[]}}>('/api/v1/inventory?'+params.toString())
 inventory.value=r.inventory.data
}
async function loadMovements(){
 const r=await api<{movements:{data:StockMovement[]}}>('/api/v1/inventory/movements')
 movements.value=r.movements.data
}
async function loadOrders(){
 const r=await api<{orders:{data:Order[]}}>('/api/v1/sales?per_page=50')
 orders.value=r.orders.data
}
async function viewOrder(order:Order){
 try{const r=await api<{order:Order}>('/api/v1/sales/'+order.id);selectedOrder.value=r.order}
 catch(e){error.value=e instanceof Error?e.message:'Unable to load receipt.'}
}
function printReceipt(){window.print()}
function go(label:string){
 active.value=label;error.value='';notice.value=''
 if(label==='Permissions')loadPermissionMatrix()
 if(label==='Point of sale'){posBranch.value=branches.value[0]?String(branches.value[0].id):'';loadProducts().catch(e=>error.value=e instanceof Error?e.message:'Unable to load products.')}
 if(label==='Sales'){selectedOrder.value=null;loadOrders().catch(e=>error.value=e instanceof Error?e.message:'Unable to load sales.')}\n if(label==='Products')loadProducts().catch(e=>error.value=e instanceof Error?e.message:'Unable to load products.')
 if(label==='Inventory'){loadProducts().catch(()=>{});loadInventory().catch(e=>error.value=e instanceof Error?e.message:'Unable to load inventory.');loadMovements().catch(()=>{})}
}
function newProduct(){
 editingProduct.value=null
 productForm.value={name:'',sku:'',barcode:'',category:'',description:'',price:'0.00',cost_price:'0.00',tax_rate:'0',track_inventory:true,is_active:true}
 showProductForm.value=true
}
function editProduct(product:Product){
 editingProduct.value=product
 productForm.value={name:product.name,sku:product.sku,barcode:product.barcode||'',category:product.category||'',description:product.description||'',price:String(product.price),cost_price:String(product.cost_price),tax_rate:String(product.tax_rate),track_inventory:product.track_inventory,is_active:product.is_active}
 showProductForm.value=true
}
async function saveProduct(){
 busy.value=true;error.value=''
 try{
  const payload={...productForm.value,barcode:productForm.value.barcode||null,category:productForm.value.category||null,description:productForm.value.description||null,cost_price:productForm.value.cost_price||0,tax_rate:productForm.value.tax_rate||0}
  if(editingProduct.value)await api('/api/v1/products/'+editingProduct.value.id,{method:'PUT',body:JSON.stringify(payload)})
  else await api('/api/v1/products',{method:'POST',body:JSON.stringify(payload)})
  await loadProducts();showProductForm.value=false;notice.value=editingProduct.value?'Product updated.':'Product created.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to save product.'}
 finally{busy.value=false}
}
async function adjustStock(){
 busy.value=true;error.value=''
 try{
  await api('/api/v1/inventory/adjustments',{method:'POST',body:JSON.stringify({...stockForm.value,branch_id:Number(stockForm.value.branch_id),product_id:Number(stockForm.value.product_id),quantity_change:Number(stockForm.value.quantity_change),reorder_level:stockForm.value.reorder_level===''?undefined:Number(stockForm.value.reorder_level)})})
  stockForm.value={branch_id:'',product_id:'',quantity_change:'',reorder_level:'',reason:''}
  await loadInventory();await loadMovements();notice.value='Stock adjustment recorded.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to adjust stock.'}
 finally{busy.value=false}
}
function startAccept(){
 const params=new URLSearchParams(window.location.search)
 const resetToken=params.get('reset_token')
 const resetEmail=params.get('email')
 if(resetToken){
  mode.value='reset'
  resetForm.value={token:resetToken,email:resetEmail||'',password:'',password_confirmation:''}
  forgotEmail.value=resetEmail||''
  return
 }
 const invitationToken=params.get('token')
 if(invitationToken){mode.value='accept';acceptForm.value.token=invitationToken}
}
async function requestPasswordReset(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/forgot',{method:'POST',body:JSON.stringify({email:forgotEmail.value})})
  notice.value='If a Paydock account exists for that email, a password reset link has been sent. Please check your inbox.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to request a reset link.'}
 finally{busy.value=false}
}
async function resetPassword(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/reset',{method:'POST',body:JSON.stringify(resetForm.value)})
  login.value.email=resetForm.value.email
  resetForm.value.password='';resetForm.value.password_confirmation=''
  mode.value='login'
  notice.value='Your password has been changed successfully. Sign in with your new password.'
  window.history.replaceState({},'',window.location.pathname)
 }catch(e){error.value=e instanceof Error?e.message:'Unable to reset your password.'}
 finally{busy.value=false}
}
async function acceptInvitation(){
 busy.value=true;error.value=''
 try{await api('/api/v1/invitations/accept',{method:'POST',body:JSON.stringify(acceptForm.value)});notice.value='Invitation accepted. You can now sign in.';mode.value='login';login.value.email='';window.history.replaceState({},'',window.location.pathname)}
 catch(e){error.value=e instanceof Error?e.message:'Unable to accept invitation.'}
 finally{busy.value=false}
}
onMounted(()=>{startAccept();refresh()})
</script>
<template>
<div v-if="loading" class="loading-screen"><div class="brand-mark">P</div><span>Loading Paydock…</span></div>
<div v-else-if="!user" class="auth-shell"><div class="auth-brand"><img src="/paydock-logo-dark.svg" alt="Paydock by DOS"/><span>RETAIL MANAGEMENT, SIMPLIFIED.</span></div><section class="auth-card"><div class="auth-kicker"><i/> PAYDOCK WORKSPACE</div><h1>{{mode==='register'?'Create your business':mode==='accept'?'Accept invitation':mode==='forgot'?'Reset your password':mode==='reset'?'Choose a new password':'Welcome back'}}<b>.</b></h1><p>{{mode==='register'?'Set up your business account and first branch.':mode==='accept'?'Create your password to join the business workspace.':mode==='forgot'?'Enter the email address associated with your Paydock account.':mode==='reset'?'Create a new password for your Paydock account.':'Sign in to manage your business.'}}</p><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success">{{notice}}</div>
<form v-if="mode==='accept'" @submit.prevent="acceptInvitation"><label>New password<input v-model="acceptForm.password" type="password" minlength="10" required autocomplete="new-password"/></label><label>Confirm password<input v-model="acceptForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password"/></label><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':'Accept invitation'}} <Check :size="16"/></button></form>
<form v-else-if="mode==='forgot'" @submit.prevent="requestPasswordReset"><label>Email address<input v-model="forgotEmail" type="email" required autocomplete="email" placeholder="you@business.com"/></label><button class="primary-button full" :disabled="busy">{{busy?'Sending…':'Email me a reset link'}} <ArrowUpRight :size="16"/></button></form>
<form v-else-if="mode==='reset'" @submit.prevent="resetPassword"><label>Email address<input v-model="resetForm.email" type="email" required readonly autocomplete="username"/></label><label>New password<input v-model="resetForm.password" type="password" minlength="10" required autocomplete="new-password" placeholder="At least 10 characters"/></label><label>Confirm new password<input v-model="resetForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password" placeholder="Enter your new password again"/></label><button class="primary-button full" :disabled="busy">{{busy?'Updating password…':'Save new password'}} <Check :size="16"/></button><p class="auth-hint">For security, this reset link can only be used once and may expire.</p></form>
<form v-else @submit.prevent="authenticate"><template v-if="mode==='register'"><label>Your name<input v-model="reg.name" required autocomplete="name"/></label><label>Business name<input v-model="reg.business_name" required/></label></template><label>Email address<input v-model="authEmail" type="email" required autocomplete="email"/></label><label>Password<input v-model="authPassword" type="password" required :minlength="mode==='register'?10:undefined" autocomplete="current-password"/></label><button v-if="mode==='login'" type="button" class="text-link forgot-link" @click="forgotEmail=login.email;mode='forgot';error='';notice=''">Forgot your password?</button><label v-if="mode==='register'">Confirm password<input v-model="reg.password_confirmation" type="password" required minlength="10"/></label><div v-if="mode==='register'" class="form-grid"><label>Country<select v-model="reg.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="reg.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label></div><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':mode==='register'?'Create business workspace':'Sign in'}} <ArrowUpRight :size="16"/></button></form>
<div v-if="mode==='forgot'||mode==='reset'" class="auth-switch"><button @click="mode='login';error='';notice=''">Back to sign in</button><span v-if="mode==='reset'"> · </span><button v-if="mode==='reset'" @click="mode='forgot';forgotEmail=resetForm.email;error='';notice=''">Request a new link</button></div><div v-else-if="mode!=='accept'" class="auth-switch">{{mode==='register'?'Already registered?':'New to Paydock?'}} <button @click="mode=mode==='register'?'login':'register';error='';notice=''">{{mode==='register'?'Sign in':'Create an account'}}</button></div></section><footer class="auth-footer">© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</footer></div>
<div v-else class="app-shell"><aside class="sidebar"><div class="brand"><img class="brand-logo" src="/paydock-mark.svg" alt="Paydock"/><div class="brand-copy"><strong>paydock</strong><span>BY DOS · DIGITAL ORIGIN STUDIOS</span></div></div><div class="business-switch"><div class="business-icon"><Building2 :size="17"/></div><div class="business-copy"><strong>{{business?.name}}</strong><span>{{branches.length}} branches</span></div><ChevronDown :size="15"/></div><div class="nav-section"><p class="nav-heading">WORKSPACE</p><button v-for="n in nav.slice(0,5)" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">MANAGE</p><button v-for="n in visibleManage" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">SYSTEM</p><button v-for="n in visibleSystem" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span></button></div><div class="sidebar-bottom"><div class="secure-note"><ShieldCheck :size="17"/><span>Business workspace<br/><b>Secure foundation</b></span></div><div class="profile"><div class="avatar">{{user.name.slice(0,1)}}</div><div><strong>{{user.name}}</strong><span>{{user.role}}</span></div><button @click="signout" aria-label="Sign out"><LogOut :size="16"/></button></div></div></aside>
<main class="main-area"><header class="topbar"><div class="breadcrumbs">Workspace <span>/</span><strong>{{active}}</strong></div><div class="top-actions"><button class="icon-button"><Bell :size="18"/></button><div class="top-avatar">{{user.name.slice(0,1)}}</div></div></header><div class="content"><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success"><Check :size="15"/>{{notice}}<button @click="notice=''"><X :size="14"/></button></div>
<template v-if="active==='Overview'"><div class="welcome-row"><div><div class="eyebrow"><i/> YOUR BUSINESS, IN ONE PLACE</div><h1>{{greeting}}<b>.</b></h1><p>Your Paydock workspace is ready. Let's get your business trading.</p></div><button class="primary-button" @click="go('Settings')"><Settings2 :size="16"/> Business settings</button></div><div class="setup-banner"><div class="setup-icon"><ShieldCheck :size="21"/></div><div class="setup-text"><strong>Welcome to Paydock, {{user.name.split(' ')[0]}}</strong><span>Your business account and main branch have been created. Add locations and configure your business preferences.</span></div><button class="banner-action" @click="go('Branches')">Manage branches <ArrowUpRight :size="15"/></button></div><div class="section-title"><div><h2>Business overview</h2><p>A snapshot of your workspace activity</p></div><span class="date-filter">Today</span></div><div class="metric-grid"><article class="metric-card"><span>Gross sales</span><strong>£0.00</strong><small>Sales will appear here</small></article><article class="metric-card"><span>Orders</span><strong>0</strong><small>No orders recorded yet</small></article><article class="metric-card"><span>Branches</span><strong>{{branches.length}}</strong><small>Trading locations</small></article><article class="metric-card"><span>Team members</span><strong>{{staff.length||1}}</strong><small>Staff accounts</small></article></div><div class="lower-grid"><section class="panel"><div class="panel-heading"><div><h3>Recent activity</h3><p>Your latest business activity</p></div></div><div class="empty-state"><Activity :size="23"/><strong>No activity yet</strong><span>Sales and stock activity will appear here when trading starts.</span></div></section><section class="panel"><div class="panel-heading"><div><h3>Getting started</h3><p>Business setup checklist</p></div><span>2 of 4</span></div><div class="progress-track"><span style="width:50%"/></div><div class="check-row done"><Check :size="16"/> Business account created</div><div class="check-row done"><Check :size="16"/> Main branch created</div><div class="check-row" @click="go('Branches')">3. Add more branches <ArrowUpRight :size="15"/></div><div class="check-row" @click="go('Settings')">4. Confirm preferences <ArrowUpRight :size="15"/></div></section></div></template>

<template v-else-if="active==='Point of sale'">
<div class="pos-heading"><div><div class="eyebrow">SALES TERMINAL</div><h1>Point of sale<b>.</b></h1><p>Find products, build a basket and review the amount due.</p></div><label class="pos-branch">Trading location<select v-model="posBranch"><option value="" disabled>Select branch</option><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label></div>
<div class="pos-layout">
<section class="pos-catalogue">
<div class="pos-search"><Search :size="17"/><input v-model="posSearch" aria-label="Find products" placeholder="Search products, SKU or scan barcode…" @keyup.enter="posProducts[0]&&addToBasket(posProducts[0])"/></div>
<div class="pos-categories"><button v-for="category in posCategories" :key="category" :class="{selected:posCategory===category}" @click="posCategory=category">{{category}}</button></div>
<div v-if="posProducts.length" class="pos-product-grid">
<button v-for="p in posProducts" :key="p.id" class="pos-product-card" @click="addToBasket(p)">
<span class="pos-product-icon"><Package :size="21"/></span><strong>{{p.name}}</strong><small>{{p.sku}}</small><span class="pos-product-bottom"><b>{{currencySymbol}}{{Number(p.price).toFixed(2)}}</b><span>Add <Plus :size="14"/></span></span>
</button>
</div><div v-else class="empty-state"><Package :size="24"/><strong>No matching products</strong><span>Add products in the catalogue or change your search.</span></div>
</section>
<aside class="pos-basket panel">
<div class="pos-basket-heading"><div><h3>Current order</h3><p>{{basket.length}} {{basket.length===1?'item':'items'}} · {{posBranch?branches.find(b=>String(b.id)===posBranch)?.name:'Select a branch'}}</p></div><button class="quiet-button" :disabled="!basket.length" @click="clearBasket">Clear</button></div>
<div v-if="basket.length" class="pos-basket-lines">
<article v-for="line in basket" :key="line.product.id" class="pos-basket-line">
<div class="pos-line-main"><strong>{{line.product.name}}</strong><small>{{line.product.sku}} · {{currencySymbol}}{{Number(line.product.price).toFixed(2)}} each</small></div>
<div class="pos-line-controls"><button aria-label="Decrease quantity" @click="changeBasketQuantity(line.product.id,-1)">−</button><input :value="line.quantity" type="number" min="1" step="1" :aria-label="'Quantity for '+line.product.name" @change="setBasketQuantity(line.product.id,($event.target as HTMLInputElement).value)"/><button aria-label="Increase quantity" @click="changeBasketQuantity(line.product.id,1)">+</button><strong>{{currencySymbol}}{{(Number(line.product.price)*line.quantity).toFixed(2)}}</strong><button class="remove-line" aria-label="Remove item" @click="removeBasketLine(line.product.id)"><X :size="15"/></button></div>
</article>
</div><div v-else class="pos-empty"><ShoppingBag :size="28"/><strong>Your basket is empty</strong><span>Select a product to add it to this order.</span></div>
<div class="pos-discount"><div><strong>Discount</strong><small>Apply to the order subtotal</small></div><div class="discount-controls"><select v-model="discountType" aria-label="Discount type"><option value="amount">Amount ({{currencySymbol}})</option><option value="percent">Percentage (%)</option></select><input v-model="discountValue" type="number" min="0" :max="discountType==='percent'?100:undefined" step="0.01" aria-label="Discount value"/></div></div>
<div class="pos-totals"><div><span>Subtotal</span><strong>{{currencySymbol}}{{basketSubtotal.toFixed(2)}}</strong></div><div><span>Discount</span><strong>−{{currencySymbol}}{{basketDiscount.toFixed(2)}}</strong></div><div><span>Tax</span><strong>{{currencySymbol}}{{basketTax.toFixed(2)}}</strong></div><div class="pos-grand-total"><span>Total due</span><strong>{{currencySymbol}}{{basketTotal.toFixed(2)}}</strong></div></div>
<button class="primary-button pos-pay-button" :disabled="!basket.length||!posBranch||busy" @click="beginPayment">{{busy?'Recording sale…':'Complete sale'}} <ArrowUpRight :size="17"/></button>
<p class="pos-payment-note">Prices are treated as tax-exclusive. Tax is calculated per product after the order discount is proportionally allocated.</p>
</aside>
</div>
</template>


<template v-else-if="active==='Sales'">
<div class="page-heading no-print"><div><div class="eyebrow">TRANSACTION HISTORY</div><h1>Sales & receipts<b>.</b></h1><p>Review completed orders and print customer receipts.</p></div><button class="primary-button" @click="loadOrders"><History :size="16"/> Refresh sales</button></div>
<section v-if="selectedOrder" class="receipt-wrap">
<div class="receipt-actions no-print"><button class="quiet-button" @click="selectedOrder=null">← Back to sales</button><button class="primary-button" @click="printReceipt">Print receipt <ArrowUpRight :size="16"/></button></div>
<article class="receipt-paper">
<header class="receipt-brand"><div class="receipt-mark">P</div><div><strong>{{business?.name}}</strong><span>{{business?.legal_name&&business.legal_name!==business.name?business.legal_name:''}}</span><span v-if="business?.email">{{business.email}}</span><span v-if="business?.phone">{{business.phone}}</span></div></header>
<div class="receipt-title"><strong>SALES RECEIPT</strong><span>{{selectedOrder.order_number}}</span></div>
<div class="receipt-meta"><div><span>Date</span><strong>{{new Date(selectedOrder.created_at).toLocaleString()}}</strong></div><div><span>Branch</span><strong>{{selectedOrder.branch?.name||'—'}}</strong></div><div><span>Served by</span><strong>{{selectedOrder.user?.name||'—'}}</strong></div><div><span>Order status</span><strong>{{selectedOrder.status}}</strong></div><div><span>Payment status</span><strong>{{selectedOrder.payment_status}}</strong></div></div>
<table class="receipt-items"><thead><tr><th>Item</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody><tr v-for="item in selectedOrder.items" :key="item.id"><td><strong>{{item.product_name}}</strong><small>{{item.sku}}</small></td><td>{{Number(item.quantity).toLocaleString()}}</td><td>{{new Intl.NumberFormat(undefined,{style:'currency',currency:selectedOrder.currency}).format(Number(item.unit_price))}}</td><td>{{new Intl.NumberFormat(undefined,{style:'currency',currency:selectedOrder.currency}).format(Number(item.line_total))}}</td></tr></tbody></table>
<div class="receipt-summary"><div><span>Subtotal</span><strong>{{new Intl.NumberFormat(undefined,{style:'currency',currency:selectedOrder.currency}).format(Number(selectedOrder.subtotal))}}</strong></div><div><span>Discount</span><strong>−{{new Intl.NumberFormat(undefined,{style:'currency',currency:selectedOrder.currency}).format(Number(selectedOrder.discount_total))}}</strong></div><div><span>Tax</span><strong>{{new Intl.NumberFormat(undefined,{style:'currency',currency:selectedOrder.currency}).format(Number(selectedOrder.tax_total))}}</strong></div><div class="receipt-total"><span>Total</span><strong>{{new Intl.NumberFormat(undefined,{style:'currency',currency:selectedOrder.currency}).format(Number(selectedOrder.total))}}</strong></div></div>
<p class="receipt-payment-note">Payment status: {{selectedOrder.payment_status}}. This receipt confirms the order recorded in Paydock; it is not proof of payment unless payment is marked paid.</p><footer class="receipt-thanks">Thank you for your business.</footer>
</article></section>
<section v-else class="panel sales-list">
<div v-if="orders.length" class="sales-table"><div class="sales-row sales-head"><span>Order</span><span>Date</span><span>Branch</span><span>Status</span><span>Total</span><span></span></div>
<button v-for="order in orders" :key="order.id" class="sales-row" @click="viewOrder(order)"><strong>{{order.order_number}}</strong><span>{{new Date(order.created_at).toLocaleString()}</span><span>{{order.branch?.name||'—'}}</span><span><i :class="order.payment_status==='paid'?'paid':'pending'">{{order.payment_status}}</i></span><strong>{{new Intl.NumberFormat(undefined,{style:'currency',currency:order.currency}).format(Number(order.total))}}</strong><span class="sales-open">View receipt →</span></button></div>
<div v-else class="empty-state"><History :size="25"/><strong>No sales recorded yet</strong><span>Completed POS orders will appear here.</span></div>
</section>
</template>
\n<template v-else-if="active==='Products'">
<div class="page-heading"><div><div class="eyebrow">CATALOGUE MANAGEMENT</div><h1>Products<b>.</b></h1><p>Manage your items, identifiers, selling prices and tax settings.</p></div><button v-if="can('products.manage')" class="primary-button" @click="newProduct"><Plus :size="16"/> Add product</button></div>
<section v-if="showProductForm" class="panel form-panel"><div class="panel-heading"><div><h3>{{editingProduct?'Edit product':'Create a product'}}</h3><p>SKU must be unique within your business.</p></div><button class="icon-button" @click="showProductForm=false"><X :size="15"/></button></div>
<form class="settings-form" @submit.prevent="saveProduct"><div class="form-grid"><label>Product name<input v-model="productForm.name" required maxlength="160"/></label><label>SKU<input v-model="productForm.sku" required maxlength="64"/></label><label>Barcode<input v-model="productForm.barcode" maxlength="64"/></label><label>Category<input v-model="productForm.category" maxlength="100" placeholder="e.g. Drinks"/></label><label>Selling price ({{currencySymbol}})<input v-model="productForm.price" type="number" min="0" step="0.01" required/></label><label>Cost price ({{currencySymbol}})<input v-model="productForm.cost_price" type="number" min="0" step="0.01"/></label><label>Tax rate (%)<input v-model="productForm.tax_rate" type="number" min="0" max="100" step="0.01"/></label></div><label>Description<textarea v-model="productForm.description" rows="3" maxlength="5000"/></label><div class="product-toggles"><label><input v-model="productForm.track_inventory" type="checkbox"/> Track inventory</label><label><input v-model="productForm.is_active" type="checkbox"/> Active product</label></div><button class="primary-button" :disabled="busy">{{busy?'Saving…':'Save product'}}</button></form></section>
<section class="panel table-panel"><div class="catalogue-toolbar"><div class="search-box catalogue-search"><Search :size="15"/><input v-model="productSearch" placeholder="Search name, SKU or barcode" @keyup.enter="loadProducts"/><button class="quiet-button" aria-label="Search products" @click="loadProducts">Search</button></div><span class="muted-note">{{products.length}} products shown</span></div>
<div v-if="products.length" class="product-table"><div class="product-table-head"><span>PRODUCT</span><span>SKU / BARCODE</span><span>CATEGORY</span><span>PRICE</span><span>STATUS</span><span></span></div><article v-for="p in products" :key="p.id" class="product-table-row"><div class="product-title"><span class="product-avatar"><Package :size="17"/></span><span><strong>{{p.name}}</strong><small>{{p.track_inventory?'Inventory tracked':'Non-stock item'}}</small></span></div><div class="product-ident"><strong>{{p.sku}}</strong><small>{{p.barcode||'No barcode'}}</small></div><span class="product-category">{{p.category||'Uncategorised'}}</span><strong class="product-price">{{currencySymbol}}{{Number(p.price).toFixed(2)}}</strong><span class="status-pill" :class="{inactive:!p.is_active}">{{p.is_active?'Active':'Inactive'}}</span><button v-if="can('products.manage')" class="text-link" @click="editProduct(p)">Edit</button></article></div><div v-else class="empty-state"><Package :size="25"/><strong>No products yet</strong><span>Add your first product to start building your catalogue.</span></div></section>
</template>
<template v-else-if="active==='Inventory'">
<div class="page-heading"><div><div class="eyebrow">STOCK CONTROL</div><h1>Inventory<b>.</b></h1><p>Monitor stock by branch, record adjustments and review stock movement.</p></div></div>
<section v-if="can('inventory.manage')" class="panel form-panel"><div class="panel-heading"><div><h3>Adjust stock</h3><p>Use a positive number to add stock or a negative number to remove it.</p></div></div><form class="settings-form" @submit.prevent="adjustStock"><div class="form-grid"><label>Branch<select v-model="stockForm.branch_id" required><option value="" disabled>Select branch</option><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label><label>Product<select v-model="stockForm.product_id" required><option value="" disabled>Select product</option><option v-for="p in products" :key="p.id" :value="String(p.id)">{{p.name}} ({{p.sku}})</option></select></label><label>Quantity change<input v-model="stockForm.quantity_change" type="number" step="0.001" required placeholder="e.g. 10 or -2"/></label><label>New reorder level<input v-model="stockForm.reorder_level" type="number" min="0" step="0.001" placeholder="Leave unchanged"/></label><label class="wide-field">Reason<input v-model="stockForm.reason" maxlength="190" placeholder="e.g. Opening stock, damaged goods, stock count"/></label></div><button class="primary-button" :disabled="busy">{{busy?'Recording…':'Record adjustment'}}</button></form></section>
<section class="panel table-panel"><div class="panel-heading"><div><h3>Stock on hand</h3><p>Current quantities for each branch.</p></div><div class="inventory-filters"><select v-model="inventoryBranch" @change="loadInventory"><option value="">All branches</option><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select><label><input v-model="lowStockOnly" type="checkbox" @change="loadInventory"/> Low stock only</label><button class="quiet-button" @click="loadInventory">Refresh</button></div></div>
<div v-if="inventory.length" class="product-table"><div class="inventory-table-head"><span>PRODUCT</span><span>BRANCH</span><span>ON HAND</span><span>REORDER AT</span><span>STATUS</span></div><article v-for="row in inventory" :key="row.id" class="inventory-table-row"><div class="product-title"><span class="product-avatar"><Package :size="17"/></span><span><strong>{{row.product.name}}</strong><small>{{row.product.sku}}</small></span></div><span>{{row.branch.name}}</span><strong class="stock-number">{{Number(row.quantity).toLocaleString()}}</strong><span>{{Number(row.reorder_level).toLocaleString()}}</span><span class="status-pill" :class="{inactive:Number(row.quantity)<=Number(row.reorder_level)&&Number(row.reorder_level)>0}">{{Number(row.quantity)<=Number(row.reorder_level)&&Number(row.reorder_level)>0?'Low stock':'In stock'}}</span></article></div><div v-else class="empty-state"><Warehouse :size="25"/><strong>No stock records yet</strong><span>Stock levels are created when you record the first adjustment for a product and branch.</span></div></section>
<section class="panel table-panel"><div class="panel-heading"><div><h3>Recent stock movements</h3><p>Audit trail of stock changes.</p></div><History :size="18"/></div><div v-if="movements.length" class="movement-list"><article v-for="m in movements.slice(0,10)" :key="m.id" class="movement-row"><span class="movement-icon"><ArrowUpRight v-if="Number(m.quantity_change)>0" :size="16"/><ArrowUpRight v-else :size="16" class="movement-out"/></span><div><strong>{{m.product.name}} · {{m.branch.name}}</strong><small>{{m.reason||m.movement_type}} · {{m.user?.name||'System'}} · {{new Date(m.created_at).toLocaleString()}}</small></div><strong :class="Number(m.quantity_change)>0?'quantity-in':'quantity-out'">{{Number(m.quantity_change)>0?'+':''}}{{Number(m.quantity_change).toLocaleString()}} <small>→ {{Number(m.quantity_after).toLocaleString()}}</small></strong></article></div><div v-else class="empty-state"><History :size="23"/><strong>No stock movements yet</strong><span>Adjustments will be recorded here for traceability.</span></div></section>
</template>
<template v-else-if="active==='Branches'"><div class="page-heading"><div><div class="eyebrow">BUSINESS MANAGEMENT</div><h1>Branches<b>.</b></h1><p>Manage your business locations and trading details.</p></div><button v-if="can('branches.manage')" class="primary-button" @click="showBranch=!showBranch"><Plus :size="16"/> Add branch</button></div><section v-if="showBranch" class="panel form-panel"><div class="panel-heading"><div><h3>Create a branch</h3><p>Add another trading location.</p></div><button class="icon-button" @click="showBranch=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="addBranch"><div class="form-grid"><label>Branch name<input v-model="branch.name" required/></label><label>Branch code<input v-model="branch.code" required maxlength="32"/></label><label>City<input v-model="branch.city"/></label><label>Country<select v-model="branch.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option></select></label></div><button class="primary-button" :disabled="busy">Create branch</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Your locations</h3><p>{{branches.length}} registered branches</p></div></div><article v-for="b in branches" :key="b.id" class="branch-row"><div class="branch-icon"><MapPin :size="18"/></div><div class="branch-info"><strong>{{b.name}}</strong><span>{{b.code}} · {{b.city||'Location not specified'}} · {{b.country_code}}</span></div><span class="status-pill" :class="{inactive:!b.is_active}">{{b.is_active?'Active':'Inactive'}}</span></article></section></template>
<template v-else-if="active==='Staff'"><div class="page-heading"><div><div class="eyebrow">TEAM & ACCESS CONTROL</div><h1>Staff management<b>.</b></h1><p>Invite your team, assign roles and control access to business locations.</p></div><button v-if="can('staff.invite')" class="primary-button" @click="showInvite=!showInvite"><Plus :size="16"/> Invite staff</button></div><section v-if="showInvite" class="panel form-panel"><div class="panel-heading"><div><h3>Invite a team member</h3><p>They will receive a secure invitation by email.</p></div><button class="icon-button" @click="showInvite=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="inviteStaff"><div class="form-grid"><label>Full name<input v-model="inviteForm.name" required/></label><label>Email address<input v-model="inviteForm.email" type="email" required/></label><label>Role<select v-model="inviteForm.role"><option value="manager" v-if="user.role!=='manager'">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option><option v-if="user.role==='owner'" value="admin">Administrator</option></select></label><label>Initial branch<select v-model="inviteForm.branch_id"><option value="">No branch restriction</option><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label></div><button class="primary-button" :disabled="busy">{{busy?'Sending…':'Send invitation'}}</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Team members</h3><p>{{staff.length}} accounts in this business</p></div></div><div v-if="staff.length" class="staff-table"><article v-for="member in staff" :key="member.id" class="staff-row"><div class="staff-person"><div class="avatar">{{member.name.slice(0,1)}}</div><div><strong>{{member.name}}</strong><span>{{member.email}}</span></div></div><label v-if="canManageMember(member)" class="compact-field">Role<select :value="member.role" @change="updateStaff(member,{role:($event.target as HTMLSelectElement).value})"><option value="admin" v-if="user.role==='owner'">Administrator</option><option value="manager">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option></select></label><span v-else class="role-chip">{{member.role}}</span><label v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="compact-field">Branches<select multiple :value="member.branches.map(b=>String(b.id))" @change="updateStaff(member,{branch_ids:Array.from(($event.target as HTMLSelectElement).selectedOptions).map(o=>Number(o.value))})"><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label><div v-else class="branch-tags"><span v-for="b in member.branches" :key="b.id">{{b.code}}</span><small v-if="!member.branches.length">All branches</small></div><button v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="status-toggle" :class="{off:!member.is_active}" @click="updateStaff(member,{is_active:!member.is_active})">{{member.is_active?'Active':'Disabled'}}</button><span v-else class="status-pill" :class="{inactive:!member.is_active}">{{member.is_active?'Active':'Inactive'}}</span></article></div><div v-else class="empty-state"><Users :size="24"/><strong>No team members found</strong><span>Invite your first employee to share access to Paydock.</span></div></section><section v-if="invitations.length" class="panel table-panel"><div class="panel-heading"><div><h3>Pending invitations</h3><p>{{invitations.length}} invitations awaiting acceptance</p></div></div><article v-for="inv in invitations" :key="inv.id" class="branch-row"><div class="branch-icon"><Mail :size="18"/></div><div class="branch-info"><strong>{{inv.name}}</strong><span>{{inv.email}} · {{inv.role}} · Expires {{new Date(inv.expires_at).toLocaleDateString()}}</span></div><button v-if="can('staff.manage')" class="text-danger" @click="revokeInvitation(inv)">Revoke</button><span v-else class="status-pill">Pending</span></article></section><div v-if="!can('staff.invite')" class="permission-note"><LockKeyhole :size="16"/> Your role allows you to view the team, but not invite or modify staff access.</div></template>
<template v-else-if="active==='Permissions'"><div class="page-heading"><div><div class="eyebrow">ACCESS GOVERNANCE</div><h1>Role permissions<b>.</b></h1><p>Choose what each role can access across this business.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Permission matrix</h3><p>Changes apply to all members assigned to the selected role.</p></div><span class="role-chip">Owner has full access</span></div><div class="role-tabs"><button v-for="role in permissionRoles" :key="role" :class="{selected:selectedRole===role}" @click="selectedRole=role">{{role}}</button></div><div class="permission-list"><label v-for="(item,key) in permissionMatrix[selectedRole]" :key="key" class="permission-row"><span><strong>{{item.label}}</strong><small>{{key}}</small></span><input type="checkbox" v-model="item.allowed" :disabled="!permissionEditable"/></label></div><div class="form-actions"><span v-if="!permissionEditable" class="muted-note">Only the business owner can change role permissions.</span><button v-if="permissionEditable" class="primary-button" :disabled="busy" @click="saveRolePermissions">{{busy?'Saving…':'Save permissions'}}</button></div></section></template>
<template v-else-if="active==='Settings'"><div class="page-heading"><div><div class="eyebrow">WORKSPACE CONFIGURATION</div><h1>Business settings<b>.</b></h1><p>Manage your business identity and regional preferences.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Business details</h3><p>These details are used throughout Paydock.</p></div></div><form class="settings-form" @submit.prevent="saveSettings"><div class="form-grid"><label>Business name<input v-model="settings.name" required/></label><label>Legal name<input v-model="settings.legal_name"/></label><label>Business email<input v-model="settings.email" type="email"/></label><label>Phone<input v-model="settings.phone"/></label><label>Country<select v-model="settings.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="settings.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label><label>Timezone<input v-model="settings.timezone" required/></label></div><button class="primary-button" :disabled="busy">Save business details</button></form></section><section class="panel account-panel"><h3>Your account</h3><p>{{user.email}} · {{user.role}}</p></section></template>
<template v-else><div class="page-heading"><div class="eyebrow">PHASE 2 DEVELOPMENT</div><h1>{{active}}<b>.</b></h1><p>This module is next in the Paydock build sequence.</p></div><section class="panel coming-panel"><ShoppingBag :size="25"/><h3>{{active}} is next</h3><p>We are building this module after the catalogue and inventory foundation.</p></section></template>
<footer class="footer"><span>© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</span><span>Phase 2 · Products & Inventory</span></footer></div></main></div>
</template>
,EUR:'€',AUD:'A
const nav=[
 {label:'Overview',icon:LayoutDashboard},
 {label:'Point of sale',icon:ShoppingBag,soon:true},
 {label:'Products',icon:Warehouse,soon:true},
 {label:'Inventory',icon:Warehouse,soon:true},
 {label:'Customers',icon:Users,soon:true},
 {label:'Branches',icon:Store},
 {label:'Staff',icon:Users,permission:'staff.view'},
 {label:'Payments',icon:ShoppingBag,soon:true},
 {label:'Permissions',icon:LockKeyhole,ownerOnly:true},
 {label:'Settings',icon:Settings2,permission:'settings.manage'}
]
const visibleManage=computed(()=>nav.slice(4,8).filter(n=>!n.permission||can(n.permission)))
const visibleSystem=computed(()=>nav.slice(8).filter(n=>(!n.ownerOnly||user.value?.role==='owner')&&(!n.permission||can(n.permission))))
function can(key:string){return !!permissions.value[key]}
function canManageMember(member:StaffMember){
 const rank:Record<string,number>={staff:1,cashier:2,manager:3,admin:4,owner:5}
 return can('staff.manage')&&member.id!==user.value?.id&&(rank[member.role]||5)<(rank[user.value?.role||'staff']||0)
}
async function loadBranches(){const r=await api<{branches:Branch[]}>('/api/v1/branches');branches.value=r.branches}
async function loadStaff(){const r=await api<{staff:StaffMember[];invitations:Invitation[]}>('/api/v1/staff');staff.value=r.staff;invitations.value=r.invitations}
async function loadPermissions(){
 const mine=await api<{permissions:Record<string,boolean>}>('/api/v1/permissions/me')
 permissions.value=mine.permissions
 if(user.value&&['owner','admin'].includes(user.value.role)){
  const data=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions')
  permissionMatrix.value=data.matrix;permissionEditable.value=data.editable
 }
 if(can('staff.view'))await loadStaff()
}
async function refresh(){
 try{
  const r=await api<{user:User}>('/api/v1/me');user.value=r.user;business.value=r.user.business
  settings.value={name:r.user.business.name,legal_name:r.user.business.legal_name||'',email:r.user.business.email||'',phone:r.user.business.phone||'',timezone:r.user.business.timezone,currency:r.user.business.currency,country_code:r.user.business.country_code}
  await loadBranches();await loadPermissions()
 }catch{user.value=null}
 finally{loading.value=false}
}
async function authenticate(){
 busy.value=true;error.value='';notice.value=''
 try{
  await csrf()
  if(mode.value==='register')await api('/api/v1/register',{method:'POST',body:JSON.stringify(reg.value)})
  else await api('/api/v1/login',{method:'POST',body:JSON.stringify(login.value)})
  await refresh();notice.value='Your Paydock workspace is ready.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to sign in.'}
 finally{busy.value=false}
}
async function signout(){
 busy.value=true
 try{await api('/api/v1/logout',{method:'POST'});user.value=null;mode.value='login';permissions.value={};staff.value=[]}
 catch(e){error.value=e instanceof Error?e.message:'Unable to sign out.'}
 finally{busy.value=false}
}
async function saveSettings(){
 busy.value=true;error.value=''
 try{const r=await api<{business:Business}>('/api/v1/business',{method:'PUT',body:JSON.stringify(settings.value)});business.value=r.business;notice.value='Business details saved.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to save.'}
 finally{busy.value=false}
}
async function addBranch(){
 busy.value=true;error.value=''
 try{await api('/api/v1/branches',{method:'POST',body:JSON.stringify(branch.value)});await loadBranches();showBranch.value=false;branch.value={name:'',code:'',city:'',country_code:business.value?.country_code||'GB',timezone:business.value?.timezone||'Europe/London'};notice.value='Branch created.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to create branch.'}
 finally{busy.value=false}
}
async function inviteStaff(){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/invitations',{method:'POST',body:JSON.stringify({...inviteForm.value,branch_id:inviteForm.value.branch_id||null})});await loadStaff();showInvite.value=false;inviteForm.value={name:'',email:'',role:'staff',branch_id:''};notice.value='Invitation sent. Ask the recipient to check their inbox.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to send invitation.'}
 finally{busy.value=false}
}
async function updateStaff(member:StaffMember,patch:Record<string,unknown>){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/'+member.id,{method:'PATCH',body:JSON.stringify(patch)});await loadStaff();notice.value='Staff access updated.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to update staff access.'}
 finally{busy.value=false}
}
async function revokeInvitation(inv:Invitation){
 if(!window.confirm('Revoke the invitation for '+inv.email+'?'))return
 busy.value=true
 try{await api('/api/v1/staff/invitations/'+inv.id,{method:'DELETE'});await loadStaff();notice.value='Invitation revoked.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to revoke invitation.'}
 finally{busy.value=false}
}
async function loadPermissionMatrix(){
 try{const r=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions');permissionMatrix.value=r.matrix;permissionEditable.value=r.editable}
 catch(e){error.value=e instanceof Error?e.message:'Unable to load permissions.'}
}
async function saveRolePermissions(){
 if(!permissionEditable.value)return
 busy.value=true;error.value=''
 try{
  const selected=permissionMatrix.value[selectedRole.value]||{}
  const data=Object.fromEntries(Object.entries(selected).map(([key,value])=>[key,value.allowed]))
  const r=await api<{matrix:PermissionMatrix}>('/api/v1/permissions',{method:'PUT',body:JSON.stringify({role:selectedRole.value,permissions:data})})
  permissionMatrix.value=r.matrix;notice.value='Permissions saved for '+selectedRole.value+'.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to save permissions.'}
 finally{busy.value=false}
}
function go(label:string){active.value=label;error.value='';notice.value='';if(label==='Permissions')loadPermissionMatrix()}
function startAccept(){
 const params=new URLSearchParams(window.location.search)
 const resetToken=params.get('reset_token')
 const resetEmail=params.get('email')
 if(resetToken){
  mode.value='reset'
  resetForm.value={token:resetToken,email:resetEmail||'',password:'',password_confirmation:''}
  forgotEmail.value=resetEmail||''
  return
 }
 const invitationToken=params.get('token')
 if(invitationToken){mode.value='accept';acceptForm.value.token=invitationToken}
}
async function requestPasswordReset(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/forgot',{method:'POST',body:JSON.stringify({email:forgotEmail.value})})
  notice.value='If a Paydock account exists for that email, a password reset link has been sent. Please check your inbox.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to request a reset link.'}
 finally{busy.value=false}
}
async function resetPassword(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/reset',{method:'POST',body:JSON.stringify(resetForm.value)})
  login.value.email=resetForm.value.email
  resetForm.value.password='';resetForm.value.password_confirmation=''
  mode.value='login'
  notice.value='Your password has been changed successfully. Sign in with your new password.'
  window.history.replaceState({},'',window.location.pathname)
 }catch(e){error.value=e instanceof Error?e.message:'Unable to reset your password.'}
 finally{busy.value=false}
}
async function acceptInvitation(){
 busy.value=true;error.value=''
 try{await api('/api/v1/invitations/accept',{method:'POST',body:JSON.stringify(acceptForm.value)});notice.value='Invitation accepted. You can now sign in.';mode.value='login';login.value.email='';window.history.replaceState({},'',window.location.pathname)}
 catch(e){error.value=e instanceof Error?e.message:'Unable to accept invitation.'}
 finally{busy.value=false}
}
onMounted(()=>{startAccept();refresh()})
</script>
<template>
<div v-if="loading" class="loading-screen"><div class="brand-mark">P</div><span>Loading Paydock…</span></div>
<div v-else-if="!user" class="auth-shell"><div class="auth-brand"><img src="/paydock-logo-dark.svg" alt="Paydock by DOS"/><span>RETAIL MANAGEMENT, SIMPLIFIED.</span></div><section class="auth-card"><div class="auth-kicker"><i/> PAYDOCK WORKSPACE</div><h1>{{mode==='register'?'Create your business':mode==='accept'?'Accept invitation':mode==='forgot'?'Reset your password':mode==='reset'?'Choose a new password':'Welcome back'}}<b>.</b></h1><p>{{mode==='register'?'Set up your business account and first branch.':mode==='accept'?'Create your password to join the business workspace.':mode==='forgot'?'Enter the email address associated with your Paydock account.':mode==='reset'?'Create a new password for your Paydock account.':'Sign in to manage your business.'}}</p><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success">{{notice}}</div>
<form v-if="mode==='accept'" @submit.prevent="acceptInvitation"><label>New password<input v-model="acceptForm.password" type="password" minlength="10" required autocomplete="new-password"/></label><label>Confirm password<input v-model="acceptForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password"/></label><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':'Accept invitation'}} <Check :size="16"/></button></form>
<form v-else-if="mode==='forgot'" @submit.prevent="requestPasswordReset"><label>Email address<input v-model="forgotEmail" type="email" required autocomplete="email" placeholder="you@business.com"/></label><button class="primary-button full" :disabled="busy">{{busy?'Sending…':'Email me a reset link'}} <ArrowUpRight :size="16"/></button></form>
<form v-else-if="mode==='reset'" @submit.prevent="resetPassword"><label>Email address<input v-model="resetForm.email" type="email" required readonly autocomplete="username"/></label><label>New password<input v-model="resetForm.password" type="password" minlength="10" required autocomplete="new-password" placeholder="At least 10 characters"/></label><label>Confirm new password<input v-model="resetForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password" placeholder="Enter your new password again"/></label><button class="primary-button full" :disabled="busy">{{busy?'Updating password…':'Save new password'}} <Check :size="16"/></button><p class="auth-hint">For security, this reset link can only be used once and may expire.</p></form>
<form v-else @submit.prevent="authenticate"><template v-if="mode==='register'"><label>Your name<input v-model="reg.name" required autocomplete="name"/></label><label>Business name<input v-model="reg.business_name" required/></label></template><label>Email address<input v-model="authEmail" type="email" required autocomplete="email"/></label><label>Password<input v-model="authPassword" type="password" required :minlength="mode==='register'?10:undefined" autocomplete="current-password"/></label><button v-if="mode==='login'" type="button" class="text-link forgot-link" @click="forgotEmail=login.email;mode='forgot';error='';notice=''">Forgot your password?</button><label v-if="mode==='register'">Confirm password<input v-model="reg.password_confirmation" type="password" required minlength="10"/></label><div v-if="mode==='register'" class="form-grid"><label>Country<select v-model="reg.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="reg.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label></div><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':mode==='register'?'Create business workspace':'Sign in'}} <ArrowUpRight :size="16"/></button></form>
<div v-if="mode==='forgot'||mode==='reset'" class="auth-switch"><button @click="mode='login';error='';notice=''">Back to sign in</button><span v-if="mode==='reset'"> · </span><button v-if="mode==='reset'" @click="mode='forgot';forgotEmail=resetForm.email;error='';notice=''">Request a new link</button></div><div v-else-if="mode!=='accept'" class="auth-switch">{{mode==='register'?'Already registered?':'New to Paydock?'}} <button @click="mode=mode==='register'?'login':'register';error='';notice=''">{{mode==='register'?'Sign in':'Create an account'}}</button></div></section><footer class="auth-footer">© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</footer></div>
<div v-else class="app-shell"><aside class="sidebar"><div class="brand"><img class="brand-logo" src="/paydock-mark.svg" alt="Paydock"/><div class="brand-copy"><strong>paydock</strong><span>BY DOS · DIGITAL ORIGIN STUDIOS</span></div></div><div class="business-switch"><div class="business-icon"><Building2 :size="17"/></div><div class="business-copy"><strong>{{business?.name}}</strong><span>{{branches.length}} branches</span></div><ChevronDown :size="15"/></div><div class="nav-section"><p class="nav-heading">WORKSPACE</p><button v-for="n in nav.slice(0,4)" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">MANAGE</p><button v-for="n in visibleManage" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">SYSTEM</p><button v-for="n in visibleSystem" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span></button></div><div class="sidebar-bottom"><div class="secure-note"><ShieldCheck :size="17"/><span>Business workspace<br/><b>Secure foundation</b></span></div><div class="profile"><div class="avatar">{{user.name.slice(0,1)}}</div><div><strong>{{user.name}}</strong><span>{{user.role}}</span></div><button @click="signout" aria-label="Sign out"><LogOut :size="16"/></button></div></div></aside>
<main class="main-area"><header class="topbar"><div class="breadcrumbs">Workspace <span>/</span><strong>{{active}}</strong></div><div class="top-actions"><button class="icon-button"><Bell :size="18"/></button><div class="top-avatar">{{user.name.slice(0,1)}}</div></div></header><div class="content"><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success"><Check :size="15"/>{{notice}}<button @click="notice=''"><X :size="14"/></button></div>
<template v-if="active==='Overview'"><div class="welcome-row"><div><div class="eyebrow"><i/> YOUR BUSINESS, IN ONE PLACE</div><h1>{{greeting}}<b>.</b></h1><p>Your Paydock workspace is ready. Let's get your business trading.</p></div><button class="primary-button" @click="go('Settings')"><Settings2 :size="16"/> Business settings</button></div><div class="setup-banner"><div class="setup-icon"><ShieldCheck :size="21"/></div><div class="setup-text"><strong>Welcome to Paydock, {{user.name.split(' ')[0]}}</strong><span>Your business account and main branch have been created. Add locations and configure your business preferences.</span></div><button class="banner-action" @click="go('Branches')">Manage branches <ArrowUpRight :size="15"/></button></div><div class="section-title"><div><h2>Business overview</h2><p>A snapshot of your workspace activity</p></div><span class="date-filter">Today</span></div><div class="metric-grid"><article class="metric-card"><span>Gross sales</span><strong>£0.00</strong><small>Sales will appear here</small></article><article class="metric-card"><span>Orders</span><strong>0</strong><small>No orders recorded yet</small></article><article class="metric-card"><span>Branches</span><strong>{{branches.length}}</strong><small>Trading locations</small></article><article class="metric-card"><span>Team members</span><strong>{{staff.length||1}}</strong><small>Staff accounts</small></article></div><div class="lower-grid"><section class="panel"><div class="panel-heading"><div><h3>Recent activity</h3><p>Your latest business activity</p></div></div><div class="empty-state"><Activity :size="23"/><strong>No activity yet</strong><span>Sales and stock activity will appear here when trading starts.</span></div></section><section class="panel"><div class="panel-heading"><div><h3>Getting started</h3><p>Business setup checklist</p></div><span>2 of 4</span></div><div class="progress-track"><span style="width:50%"/></div><div class="check-row done"><Check :size="16"/> Business account created</div><div class="check-row done"><Check :size="16"/> Main branch created</div><div class="check-row" @click="go('Branches')">3. Add more branches <ArrowUpRight :size="15"/></div><div class="check-row" @click="go('Settings')">4. Confirm preferences <ArrowUpRight :size="15"/></div></section></div></template>
<template v-else-if="active==='Branches'"><div class="page-heading"><div><div class="eyebrow">BUSINESS MANAGEMENT</div><h1>Branches<b>.</b></h1><p>Manage your business locations and trading details.</p></div><button v-if="can('branches.manage')" class="primary-button" @click="showBranch=!showBranch"><Plus :size="16"/> Add branch</button></div><section v-if="showBranch" class="panel form-panel"><div class="panel-heading"><div><h3>Create a branch</h3><p>Add another trading location.</p></div><button class="icon-button" @click="showBranch=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="addBranch"><div class="form-grid"><label>Branch name<input v-model="branch.name" required/></label><label>Branch code<input v-model="branch.code" required maxlength="32"/></label><label>City<input v-model="branch.city"/></label><label>Country<select v-model="branch.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option></select></label></div><button class="primary-button" :disabled="busy">Create branch</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Your locations</h3><p>{{branches.length}} registered branches</p></div></div><article v-for="b in branches" :key="b.id" class="branch-row"><div class="branch-icon"><MapPin :size="18"/></div><div class="branch-info"><strong>{{b.name}}</strong><span>{{b.code}} · {{b.city||'Location not specified'}} · {{b.country_code}}</span></div><span class="status-pill" :class="{inactive:!b.is_active}">{{b.is_active?'Active':'Inactive'}}</span></article></section></template>
<template v-else-if="active==='Staff'"><div class="page-heading"><div><div class="eyebrow">TEAM & ACCESS CONTROL</div><h1>Staff management<b>.</b></h1><p>Invite your team, assign roles and control access to business locations.</p></div><button v-if="can('staff.invite')" class="primary-button" @click="showInvite=!showInvite"><Plus :size="16"/> Invite staff</button></div><section v-if="showInvite" class="panel form-panel"><div class="panel-heading"><div><h3>Invite a team member</h3><p>They will receive a secure invitation by email.</p></div><button class="icon-button" @click="showInvite=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="inviteStaff"><div class="form-grid"><label>Full name<input v-model="inviteForm.name" required/></label><label>Email address<input v-model="inviteForm.email" type="email" required/></label><label>Role<select v-model="inviteForm.role"><option value="manager" v-if="user.role!=='manager'">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option><option v-if="user.role==='owner'" value="admin">Administrator</option></select></label><label>Initial branch<select v-model="inviteForm.branch_id"><option value="">No branch restriction</option><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label></div><button class="primary-button" :disabled="busy">{{busy?'Sending…':'Send invitation'}}</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Team members</h3><p>{{staff.length}} accounts in this business</p></div></div><div v-if="staff.length" class="staff-table"><article v-for="member in staff" :key="member.id" class="staff-row"><div class="staff-person"><div class="avatar">{{member.name.slice(0,1)}}</div><div><strong>{{member.name}}</strong><span>{{member.email}}</span></div></div><label v-if="canManageMember(member)" class="compact-field">Role<select :value="member.role" @change="updateStaff(member,{role:($event.target as HTMLSelectElement).value})"><option value="admin" v-if="user.role==='owner'">Administrator</option><option value="manager">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option></select></label><span v-else class="role-chip">{{member.role}}</span><label v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="compact-field">Branches<select multiple :value="member.branches.map(b=>String(b.id))" @change="updateStaff(member,{branch_ids:Array.from(($event.target as HTMLSelectElement).selectedOptions).map(o=>Number(o.value))})"><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label><div v-else class="branch-tags"><span v-for="b in member.branches" :key="b.id">{{b.code}}</span><small v-if="!member.branches.length">All branches</small></div><button v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="status-toggle" :class="{off:!member.is_active}" @click="updateStaff(member,{is_active:!member.is_active})">{{member.is_active?'Active':'Disabled'}}</button><span v-else class="status-pill" :class="{inactive:!member.is_active}">{{member.is_active?'Active':'Inactive'}}</span></article></div><div v-else class="empty-state"><Users :size="24"/><strong>No team members found</strong><span>Invite your first employee to share access to Paydock.</span></div></section><section v-if="invitations.length" class="panel table-panel"><div class="panel-heading"><div><h3>Pending invitations</h3><p>{{invitations.length}} invitations awaiting acceptance</p></div></div><article v-for="inv in invitations" :key="inv.id" class="branch-row"><div class="branch-icon"><Mail :size="18"/></div><div class="branch-info"><strong>{{inv.name}}</strong><span>{{inv.email}} · {{inv.role}} · Expires {{new Date(inv.expires_at).toLocaleDateString()}}</span></div><button v-if="can('staff.manage')" class="text-danger" @click="revokeInvitation(inv)">Revoke</button><span v-else class="status-pill">Pending</span></article></section><div v-if="!can('staff.invite')" class="permission-note"><LockKeyhole :size="16"/> Your role allows you to view the team, but not invite or modify staff access.</div></template>
<template v-else-if="active==='Permissions'"><div class="page-heading"><div><div class="eyebrow">ACCESS GOVERNANCE</div><h1>Role permissions<b>.</b></h1><p>Choose what each role can access across this business.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Permission matrix</h3><p>Changes apply to all members assigned to the selected role.</p></div><span class="role-chip">Owner has full access</span></div><div class="role-tabs"><button v-for="role in permissionRoles" :key="role" :class="{selected:selectedRole===role}" @click="selectedRole=role">{{role}}</button></div><div class="permission-list"><label v-for="(item,key) in permissionMatrix[selectedRole]" :key="key" class="permission-row"><span><strong>{{item.label}}</strong><small>{{key}}</small></span><input type="checkbox" v-model="item.allowed" :disabled="!permissionEditable"/></label></div><div class="form-actions"><span v-if="!permissionEditable" class="muted-note">Only the business owner can change role permissions.</span><button v-if="permissionEditable" class="primary-button" :disabled="busy" @click="saveRolePermissions">{{busy?'Saving…':'Save permissions'}}</button></div></section></template>
<template v-else-if="active==='Settings'"><div class="page-heading"><div><div class="eyebrow">WORKSPACE CONFIGURATION</div><h1>Business settings<b>.</b></h1><p>Manage your business identity and regional preferences.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Business details</h3><p>These details are used throughout Paydock.</p></div></div><form class="settings-form" @submit.prevent="saveSettings"><div class="form-grid"><label>Business name<input v-model="settings.name" required/></label><label>Legal name<input v-model="settings.legal_name"/></label><label>Business email<input v-model="settings.email" type="email"/></label><label>Phone<input v-model="settings.phone"/></label><label>Country<select v-model="settings.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="settings.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label><label>Timezone<input v-model="settings.timezone" required/></label></div><button class="primary-button" :disabled="busy">Save business details</button></form></section><section class="panel account-panel"><h3>Your account</h3><p>{{user.email}} · {{user.role}}</p></section></template>
<template v-else><div class="page-heading"><div class="eyebrow">COMING IN A FUTURE PHASE</div><h1>{{active}}<b>.</b></h1><p>This module will be enabled as Paydock development progresses.</p></div><section class="panel coming-panel"><ShoppingBag :size="25"/><h3>{{active}} is coming soon</h3><p>We're completing the business foundation before enabling this module.</p></section></template>
<footer class="footer"><span>© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</span><span>Phase 1 · Foundation</span></footer></div></main></div>
</template>
,CAD:'C
const nav=[
 {label:'Overview',icon:LayoutDashboard},
 {label:'Point of sale',icon:ShoppingBag,soon:true},
 {label:'Products',icon:Warehouse,soon:true},
 {label:'Inventory',icon:Warehouse,soon:true},
 {label:'Customers',icon:Users,soon:true},
 {label:'Branches',icon:Store},
 {label:'Staff',icon:Users,permission:'staff.view'},
 {label:'Payments',icon:ShoppingBag,soon:true},
 {label:'Permissions',icon:LockKeyhole,ownerOnly:true},
 {label:'Settings',icon:Settings2,permission:'settings.manage'}
]
const visibleManage=computed(()=>nav.slice(4,8).filter(n=>!n.permission||can(n.permission)))
const visibleSystem=computed(()=>nav.slice(8).filter(n=>(!n.ownerOnly||user.value?.role==='owner')&&(!n.permission||can(n.permission))))
function can(key:string){return !!permissions.value[key]}
function canManageMember(member:StaffMember){
 const rank:Record<string,number>={staff:1,cashier:2,manager:3,admin:4,owner:5}
 return can('staff.manage')&&member.id!==user.value?.id&&(rank[member.role]||5)<(rank[user.value?.role||'staff']||0)
}
async function loadBranches(){const r=await api<{branches:Branch[]}>('/api/v1/branches');branches.value=r.branches}
async function loadStaff(){const r=await api<{staff:StaffMember[];invitations:Invitation[]}>('/api/v1/staff');staff.value=r.staff;invitations.value=r.invitations}
async function loadPermissions(){
 const mine=await api<{permissions:Record<string,boolean>}>('/api/v1/permissions/me')
 permissions.value=mine.permissions
 if(user.value&&['owner','admin'].includes(user.value.role)){
  const data=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions')
  permissionMatrix.value=data.matrix;permissionEditable.value=data.editable
 }
 if(can('staff.view'))await loadStaff()
}
async function refresh(){
 try{
  const r=await api<{user:User}>('/api/v1/me');user.value=r.user;business.value=r.user.business
  settings.value={name:r.user.business.name,legal_name:r.user.business.legal_name||'',email:r.user.business.email||'',phone:r.user.business.phone||'',timezone:r.user.business.timezone,currency:r.user.business.currency,country_code:r.user.business.country_code}
  await loadBranches();await loadPermissions()
 }catch{user.value=null}
 finally{loading.value=false}
}
async function authenticate(){
 busy.value=true;error.value='';notice.value=''
 try{
  await csrf()
  if(mode.value==='register')await api('/api/v1/register',{method:'POST',body:JSON.stringify(reg.value)})
  else await api('/api/v1/login',{method:'POST',body:JSON.stringify(login.value)})
  await refresh();notice.value='Your Paydock workspace is ready.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to sign in.'}
 finally{busy.value=false}
}
async function signout(){
 busy.value=true
 try{await api('/api/v1/logout',{method:'POST'});user.value=null;mode.value='login';permissions.value={};staff.value=[]}
 catch(e){error.value=e instanceof Error?e.message:'Unable to sign out.'}
 finally{busy.value=false}
}
async function saveSettings(){
 busy.value=true;error.value=''
 try{const r=await api<{business:Business}>('/api/v1/business',{method:'PUT',body:JSON.stringify(settings.value)});business.value=r.business;notice.value='Business details saved.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to save.'}
 finally{busy.value=false}
}
async function addBranch(){
 busy.value=true;error.value=''
 try{await api('/api/v1/branches',{method:'POST',body:JSON.stringify(branch.value)});await loadBranches();showBranch.value=false;branch.value={name:'',code:'',city:'',country_code:business.value?.country_code||'GB',timezone:business.value?.timezone||'Europe/London'};notice.value='Branch created.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to create branch.'}
 finally{busy.value=false}
}
async function inviteStaff(){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/invitations',{method:'POST',body:JSON.stringify({...inviteForm.value,branch_id:inviteForm.value.branch_id||null})});await loadStaff();showInvite.value=false;inviteForm.value={name:'',email:'',role:'staff',branch_id:''};notice.value='Invitation sent. Ask the recipient to check their inbox.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to send invitation.'}
 finally{busy.value=false}
}
async function updateStaff(member:StaffMember,patch:Record<string,unknown>){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/'+member.id,{method:'PATCH',body:JSON.stringify(patch)});await loadStaff();notice.value='Staff access updated.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to update staff access.'}
 finally{busy.value=false}
}
async function revokeInvitation(inv:Invitation){
 if(!window.confirm('Revoke the invitation for '+inv.email+'?'))return
 busy.value=true
 try{await api('/api/v1/staff/invitations/'+inv.id,{method:'DELETE'});await loadStaff();notice.value='Invitation revoked.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to revoke invitation.'}
 finally{busy.value=false}
}
async function loadPermissionMatrix(){
 try{const r=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions');permissionMatrix.value=r.matrix;permissionEditable.value=r.editable}
 catch(e){error.value=e instanceof Error?e.message:'Unable to load permissions.'}
}
async function saveRolePermissions(){
 if(!permissionEditable.value)return
 busy.value=true;error.value=''
 try{
  const selected=permissionMatrix.value[selectedRole.value]||{}
  const data=Object.fromEntries(Object.entries(selected).map(([key,value])=>[key,value.allowed]))
  const r=await api<{matrix:PermissionMatrix}>('/api/v1/permissions',{method:'PUT',body:JSON.stringify({role:selectedRole.value,permissions:data})})
  permissionMatrix.value=r.matrix;notice.value='Permissions saved for '+selectedRole.value+'.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to save permissions.'}
 finally{busy.value=false}
}
function go(label:string){active.value=label;error.value='';notice.value='';if(label==='Permissions')loadPermissionMatrix()}
function startAccept(){
 const params=new URLSearchParams(window.location.search)
 const resetToken=params.get('reset_token')
 const resetEmail=params.get('email')
 if(resetToken){
  mode.value='reset'
  resetForm.value={token:resetToken,email:resetEmail||'',password:'',password_confirmation:''}
  forgotEmail.value=resetEmail||''
  return
 }
 const invitationToken=params.get('token')
 if(invitationToken){mode.value='accept';acceptForm.value.token=invitationToken}
}
async function requestPasswordReset(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/forgot',{method:'POST',body:JSON.stringify({email:forgotEmail.value})})
  notice.value='If a Paydock account exists for that email, a password reset link has been sent. Please check your inbox.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to request a reset link.'}
 finally{busy.value=false}
}
async function resetPassword(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/reset',{method:'POST',body:JSON.stringify(resetForm.value)})
  login.value.email=resetForm.value.email
  resetForm.value.password='';resetForm.value.password_confirmation=''
  mode.value='login'
  notice.value='Your password has been changed successfully. Sign in with your new password.'
  window.history.replaceState({},'',window.location.pathname)
 }catch(e){error.value=e instanceof Error?e.message:'Unable to reset your password.'}
 finally{busy.value=false}
}
async function acceptInvitation(){
 busy.value=true;error.value=''
 try{await api('/api/v1/invitations/accept',{method:'POST',body:JSON.stringify(acceptForm.value)});notice.value='Invitation accepted. You can now sign in.';mode.value='login';login.value.email='';window.history.replaceState({},'',window.location.pathname)}
 catch(e){error.value=e instanceof Error?e.message:'Unable to accept invitation.'}
 finally{busy.value=false}
}
onMounted(()=>{startAccept();refresh()})
</script>
<template>
<div v-if="loading" class="loading-screen"><div class="brand-mark">P</div><span>Loading Paydock…</span></div>
<div v-else-if="!user" class="auth-shell"><div class="auth-brand"><img src="/paydock-logo-dark.svg" alt="Paydock by DOS"/><span>RETAIL MANAGEMENT, SIMPLIFIED.</span></div><section class="auth-card"><div class="auth-kicker"><i/> PAYDOCK WORKSPACE</div><h1>{{mode==='register'?'Create your business':mode==='accept'?'Accept invitation':mode==='forgot'?'Reset your password':mode==='reset'?'Choose a new password':'Welcome back'}}<b>.</b></h1><p>{{mode==='register'?'Set up your business account and first branch.':mode==='accept'?'Create your password to join the business workspace.':mode==='forgot'?'Enter the email address associated with your Paydock account.':mode==='reset'?'Create a new password for your Paydock account.':'Sign in to manage your business.'}}</p><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success">{{notice}}</div>
<form v-if="mode==='accept'" @submit.prevent="acceptInvitation"><label>New password<input v-model="acceptForm.password" type="password" minlength="10" required autocomplete="new-password"/></label><label>Confirm password<input v-model="acceptForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password"/></label><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':'Accept invitation'}} <Check :size="16"/></button></form>
<form v-else-if="mode==='forgot'" @submit.prevent="requestPasswordReset"><label>Email address<input v-model="forgotEmail" type="email" required autocomplete="email" placeholder="you@business.com"/></label><button class="primary-button full" :disabled="busy">{{busy?'Sending…':'Email me a reset link'}} <ArrowUpRight :size="16"/></button></form>
<form v-else-if="mode==='reset'" @submit.prevent="resetPassword"><label>Email address<input v-model="resetForm.email" type="email" required readonly autocomplete="username"/></label><label>New password<input v-model="resetForm.password" type="password" minlength="10" required autocomplete="new-password" placeholder="At least 10 characters"/></label><label>Confirm new password<input v-model="resetForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password" placeholder="Enter your new password again"/></label><button class="primary-button full" :disabled="busy">{{busy?'Updating password…':'Save new password'}} <Check :size="16"/></button><p class="auth-hint">For security, this reset link can only be used once and may expire.</p></form>
<form v-else @submit.prevent="authenticate"><template v-if="mode==='register'"><label>Your name<input v-model="reg.name" required autocomplete="name"/></label><label>Business name<input v-model="reg.business_name" required/></label></template><label>Email address<input v-model="authEmail" type="email" required autocomplete="email"/></label><label>Password<input v-model="authPassword" type="password" required :minlength="mode==='register'?10:undefined" autocomplete="current-password"/></label><button v-if="mode==='login'" type="button" class="text-link forgot-link" @click="forgotEmail=login.email;mode='forgot';error='';notice=''">Forgot your password?</button><label v-if="mode==='register'">Confirm password<input v-model="reg.password_confirmation" type="password" required minlength="10"/></label><div v-if="mode==='register'" class="form-grid"><label>Country<select v-model="reg.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="reg.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label></div><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':mode==='register'?'Create business workspace':'Sign in'}} <ArrowUpRight :size="16"/></button></form>
<div v-if="mode==='forgot'||mode==='reset'" class="auth-switch"><button @click="mode='login';error='';notice=''">Back to sign in</button><span v-if="mode==='reset'"> · </span><button v-if="mode==='reset'" @click="mode='forgot';forgotEmail=resetForm.email;error='';notice=''">Request a new link</button></div><div v-else-if="mode!=='accept'" class="auth-switch">{{mode==='register'?'Already registered?':'New to Paydock?'}} <button @click="mode=mode==='register'?'login':'register';error='';notice=''">{{mode==='register'?'Sign in':'Create an account'}}</button></div></section><footer class="auth-footer">© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</footer></div>
<div v-else class="app-shell"><aside class="sidebar"><div class="brand"><img class="brand-logo" src="/paydock-mark.svg" alt="Paydock"/><div class="brand-copy"><strong>paydock</strong><span>BY DOS · DIGITAL ORIGIN STUDIOS</span></div></div><div class="business-switch"><div class="business-icon"><Building2 :size="17"/></div><div class="business-copy"><strong>{{business?.name}}</strong><span>{{branches.length}} branches</span></div><ChevronDown :size="15"/></div><div class="nav-section"><p class="nav-heading">WORKSPACE</p><button v-for="n in nav.slice(0,4)" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">MANAGE</p><button v-for="n in visibleManage" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">SYSTEM</p><button v-for="n in visibleSystem" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span></button></div><div class="sidebar-bottom"><div class="secure-note"><ShieldCheck :size="17"/><span>Business workspace<br/><b>Secure foundation</b></span></div><div class="profile"><div class="avatar">{{user.name.slice(0,1)}}</div><div><strong>{{user.name}}</strong><span>{{user.role}}</span></div><button @click="signout" aria-label="Sign out"><LogOut :size="16"/></button></div></div></aside>
<main class="main-area"><header class="topbar"><div class="breadcrumbs">Workspace <span>/</span><strong>{{active}}</strong></div><div class="top-actions"><button class="icon-button"><Bell :size="18"/></button><div class="top-avatar">{{user.name.slice(0,1)}}</div></div></header><div class="content"><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success"><Check :size="15"/>{{notice}}<button @click="notice=''"><X :size="14"/></button></div>
<template v-if="active==='Overview'"><div class="welcome-row"><div><div class="eyebrow"><i/> YOUR BUSINESS, IN ONE PLACE</div><h1>{{greeting}}<b>.</b></h1><p>Your Paydock workspace is ready. Let's get your business trading.</p></div><button class="primary-button" @click="go('Settings')"><Settings2 :size="16"/> Business settings</button></div><div class="setup-banner"><div class="setup-icon"><ShieldCheck :size="21"/></div><div class="setup-text"><strong>Welcome to Paydock, {{user.name.split(' ')[0]}}</strong><span>Your business account and main branch have been created. Add locations and configure your business preferences.</span></div><button class="banner-action" @click="go('Branches')">Manage branches <ArrowUpRight :size="15"/></button></div><div class="section-title"><div><h2>Business overview</h2><p>A snapshot of your workspace activity</p></div><span class="date-filter">Today</span></div><div class="metric-grid"><article class="metric-card"><span>Gross sales</span><strong>£0.00</strong><small>Sales will appear here</small></article><article class="metric-card"><span>Orders</span><strong>0</strong><small>No orders recorded yet</small></article><article class="metric-card"><span>Branches</span><strong>{{branches.length}}</strong><small>Trading locations</small></article><article class="metric-card"><span>Team members</span><strong>{{staff.length||1}}</strong><small>Staff accounts</small></article></div><div class="lower-grid"><section class="panel"><div class="panel-heading"><div><h3>Recent activity</h3><p>Your latest business activity</p></div></div><div class="empty-state"><Activity :size="23"/><strong>No activity yet</strong><span>Sales and stock activity will appear here when trading starts.</span></div></section><section class="panel"><div class="panel-heading"><div><h3>Getting started</h3><p>Business setup checklist</p></div><span>2 of 4</span></div><div class="progress-track"><span style="width:50%"/></div><div class="check-row done"><Check :size="16"/> Business account created</div><div class="check-row done"><Check :size="16"/> Main branch created</div><div class="check-row" @click="go('Branches')">3. Add more branches <ArrowUpRight :size="15"/></div><div class="check-row" @click="go('Settings')">4. Confirm preferences <ArrowUpRight :size="15"/></div></section></div></template>
<template v-else-if="active==='Branches'"><div class="page-heading"><div><div class="eyebrow">BUSINESS MANAGEMENT</div><h1>Branches<b>.</b></h1><p>Manage your business locations and trading details.</p></div><button v-if="can('branches.manage')" class="primary-button" @click="showBranch=!showBranch"><Plus :size="16"/> Add branch</button></div><section v-if="showBranch" class="panel form-panel"><div class="panel-heading"><div><h3>Create a branch</h3><p>Add another trading location.</p></div><button class="icon-button" @click="showBranch=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="addBranch"><div class="form-grid"><label>Branch name<input v-model="branch.name" required/></label><label>Branch code<input v-model="branch.code" required maxlength="32"/></label><label>City<input v-model="branch.city"/></label><label>Country<select v-model="branch.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option></select></label></div><button class="primary-button" :disabled="busy">Create branch</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Your locations</h3><p>{{branches.length}} registered branches</p></div></div><article v-for="b in branches" :key="b.id" class="branch-row"><div class="branch-icon"><MapPin :size="18"/></div><div class="branch-info"><strong>{{b.name}}</strong><span>{{b.code}} · {{b.city||'Location not specified'}} · {{b.country_code}}</span></div><span class="status-pill" :class="{inactive:!b.is_active}">{{b.is_active?'Active':'Inactive'}}</span></article></section></template>
<template v-else-if="active==='Staff'"><div class="page-heading"><div><div class="eyebrow">TEAM & ACCESS CONTROL</div><h1>Staff management<b>.</b></h1><p>Invite your team, assign roles and control access to business locations.</p></div><button v-if="can('staff.invite')" class="primary-button" @click="showInvite=!showInvite"><Plus :size="16"/> Invite staff</button></div><section v-if="showInvite" class="panel form-panel"><div class="panel-heading"><div><h3>Invite a team member</h3><p>They will receive a secure invitation by email.</p></div><button class="icon-button" @click="showInvite=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="inviteStaff"><div class="form-grid"><label>Full name<input v-model="inviteForm.name" required/></label><label>Email address<input v-model="inviteForm.email" type="email" required/></label><label>Role<select v-model="inviteForm.role"><option value="manager" v-if="user.role!=='manager'">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option><option v-if="user.role==='owner'" value="admin">Administrator</option></select></label><label>Initial branch<select v-model="inviteForm.branch_id"><option value="">No branch restriction</option><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label></div><button class="primary-button" :disabled="busy">{{busy?'Sending…':'Send invitation'}}</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Team members</h3><p>{{staff.length}} accounts in this business</p></div></div><div v-if="staff.length" class="staff-table"><article v-for="member in staff" :key="member.id" class="staff-row"><div class="staff-person"><div class="avatar">{{member.name.slice(0,1)}}</div><div><strong>{{member.name}}</strong><span>{{member.email}}</span></div></div><label v-if="canManageMember(member)" class="compact-field">Role<select :value="member.role" @change="updateStaff(member,{role:($event.target as HTMLSelectElement).value})"><option value="admin" v-if="user.role==='owner'">Administrator</option><option value="manager">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option></select></label><span v-else class="role-chip">{{member.role}}</span><label v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="compact-field">Branches<select multiple :value="member.branches.map(b=>String(b.id))" @change="updateStaff(member,{branch_ids:Array.from(($event.target as HTMLSelectElement).selectedOptions).map(o=>Number(o.value))})"><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label><div v-else class="branch-tags"><span v-for="b in member.branches" :key="b.id">{{b.code}}</span><small v-if="!member.branches.length">All branches</small></div><button v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="status-toggle" :class="{off:!member.is_active}" @click="updateStaff(member,{is_active:!member.is_active})">{{member.is_active?'Active':'Disabled'}}</button><span v-else class="status-pill" :class="{inactive:!member.is_active}">{{member.is_active?'Active':'Inactive'}}</span></article></div><div v-else class="empty-state"><Users :size="24"/><strong>No team members found</strong><span>Invite your first employee to share access to Paydock.</span></div></section><section v-if="invitations.length" class="panel table-panel"><div class="panel-heading"><div><h3>Pending invitations</h3><p>{{invitations.length}} invitations awaiting acceptance</p></div></div><article v-for="inv in invitations" :key="inv.id" class="branch-row"><div class="branch-icon"><Mail :size="18"/></div><div class="branch-info"><strong>{{inv.name}}</strong><span>{{inv.email}} · {{inv.role}} · Expires {{new Date(inv.expires_at).toLocaleDateString()}}</span></div><button v-if="can('staff.manage')" class="text-danger" @click="revokeInvitation(inv)">Revoke</button><span v-else class="status-pill">Pending</span></article></section><div v-if="!can('staff.invite')" class="permission-note"><LockKeyhole :size="16"/> Your role allows you to view the team, but not invite or modify staff access.</div></template>
<template v-else-if="active==='Permissions'"><div class="page-heading"><div><div class="eyebrow">ACCESS GOVERNANCE</div><h1>Role permissions<b>.</b></h1><p>Choose what each role can access across this business.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Permission matrix</h3><p>Changes apply to all members assigned to the selected role.</p></div><span class="role-chip">Owner has full access</span></div><div class="role-tabs"><button v-for="role in permissionRoles" :key="role" :class="{selected:selectedRole===role}" @click="selectedRole=role">{{role}}</button></div><div class="permission-list"><label v-for="(item,key) in permissionMatrix[selectedRole]" :key="key" class="permission-row"><span><strong>{{item.label}}</strong><small>{{key}}</small></span><input type="checkbox" v-model="item.allowed" :disabled="!permissionEditable"/></label></div><div class="form-actions"><span v-if="!permissionEditable" class="muted-note">Only the business owner can change role permissions.</span><button v-if="permissionEditable" class="primary-button" :disabled="busy" @click="saveRolePermissions">{{busy?'Saving…':'Save permissions'}}</button></div></section></template>
<template v-else-if="active==='Settings'"><div class="page-heading"><div><div class="eyebrow">WORKSPACE CONFIGURATION</div><h1>Business settings<b>.</b></h1><p>Manage your business identity and regional preferences.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Business details</h3><p>These details are used throughout Paydock.</p></div></div><form class="settings-form" @submit.prevent="saveSettings"><div class="form-grid"><label>Business name<input v-model="settings.name" required/></label><label>Legal name<input v-model="settings.legal_name"/></label><label>Business email<input v-model="settings.email" type="email"/></label><label>Phone<input v-model="settings.phone"/></label><label>Country<select v-model="settings.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="settings.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label><label>Timezone<input v-model="settings.timezone" required/></label></div><button class="primary-button" :disabled="busy">Save business details</button></form></section><section class="panel account-panel"><h3>Your account</h3><p>{{user.email}} · {{user.role}}</p></section></template>
<template v-else><div class="page-heading"><div class="eyebrow">COMING IN A FUTURE PHASE</div><h1>{{active}}<b>.</b></h1><p>This module will be enabled as Paydock development progresses.</p></div><section class="panel coming-panel"><ShoppingBag :size="25"/><h3>{{active}} is coming soon</h3><p>We're completing the business foundation before enabling this module.</p></section></template>
<footer class="footer"><span>© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</span><span>Phase 1 · Foundation</span></footer></div></main></div>
</template>
}[business.value?.currency||'GBP']||'£'))
const nav=[
 {label:'Overview',icon:LayoutDashboard},
 {label:'Point of sale',icon:ShoppingBag,soon:true},
 {label:'Products',icon:Warehouse,soon:true},
 {label:'Inventory',icon:Warehouse,soon:true},
 {label:'Customers',icon:Users,soon:true},
 {label:'Branches',icon:Store},
 {label:'Staff',icon:Users,permission:'staff.view'},
 {label:'Payments',icon:ShoppingBag,soon:true},
 {label:'Permissions',icon:LockKeyhole,ownerOnly:true},
 {label:'Settings',icon:Settings2,permission:'settings.manage'}
]
const visibleManage=computed(()=>nav.slice(4,8).filter(n=>!n.permission||can(n.permission)))
const visibleSystem=computed(()=>nav.slice(8).filter(n=>(!n.ownerOnly||user.value?.role==='owner')&&(!n.permission||can(n.permission))))
function can(key:string){return !!permissions.value[key]}
function canManageMember(member:StaffMember){
 const rank:Record<string,number>={staff:1,cashier:2,manager:3,admin:4,owner:5}
 return can('staff.manage')&&member.id!==user.value?.id&&(rank[member.role]||5)<(rank[user.value?.role||'staff']||0)
}
async function loadBranches(){const r=await api<{branches:Branch[]}>('/api/v1/branches');branches.value=r.branches}
async function loadStaff(){const r=await api<{staff:StaffMember[];invitations:Invitation[]}>('/api/v1/staff');staff.value=r.staff;invitations.value=r.invitations}
async function loadPermissions(){
 const mine=await api<{permissions:Record<string,boolean>}>('/api/v1/permissions/me')
 permissions.value=mine.permissions
 if(user.value&&['owner','admin'].includes(user.value.role)){
  const data=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions')
  permissionMatrix.value=data.matrix;permissionEditable.value=data.editable
 }
 if(can('staff.view'))await loadStaff()
}
async function refresh(){
 try{
  const r=await api<{user:User}>('/api/v1/me');user.value=r.user;business.value=r.user.business
  settings.value={name:r.user.business.name,legal_name:r.user.business.legal_name||'',email:r.user.business.email||'',phone:r.user.business.phone||'',timezone:r.user.business.timezone,currency:r.user.business.currency,country_code:r.user.business.country_code}
  await loadBranches();await loadPermissions()
 }catch{user.value=null}
 finally{loading.value=false}
}
async function authenticate(){
 busy.value=true;error.value='';notice.value=''
 try{
  await csrf()
  if(mode.value==='register')await api('/api/v1/register',{method:'POST',body:JSON.stringify(reg.value)})
  else await api('/api/v1/login',{method:'POST',body:JSON.stringify(login.value)})
  await refresh();notice.value='Your Paydock workspace is ready.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to sign in.'}
 finally{busy.value=false}
}
async function signout(){
 busy.value=true
 try{await api('/api/v1/logout',{method:'POST'});user.value=null;mode.value='login';permissions.value={};staff.value=[]}
 catch(e){error.value=e instanceof Error?e.message:'Unable to sign out.'}
 finally{busy.value=false}
}
async function saveSettings(){
 busy.value=true;error.value=''
 try{const r=await api<{business:Business}>('/api/v1/business',{method:'PUT',body:JSON.stringify(settings.value)});business.value=r.business;notice.value='Business details saved.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to save.'}
 finally{busy.value=false}
}
async function addBranch(){
 busy.value=true;error.value=''
 try{await api('/api/v1/branches',{method:'POST',body:JSON.stringify(branch.value)});await loadBranches();showBranch.value=false;branch.value={name:'',code:'',city:'',country_code:business.value?.country_code||'GB',timezone:business.value?.timezone||'Europe/London'};notice.value='Branch created.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to create branch.'}
 finally{busy.value=false}
}
async function inviteStaff(){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/invitations',{method:'POST',body:JSON.stringify({...inviteForm.value,branch_id:inviteForm.value.branch_id||null})});await loadStaff();showInvite.value=false;inviteForm.value={name:'',email:'',role:'staff',branch_id:''};notice.value='Invitation sent. Ask the recipient to check their inbox.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to send invitation.'}
 finally{busy.value=false}
}
async function updateStaff(member:StaffMember,patch:Record<string,unknown>){
 busy.value=true;error.value=''
 try{await api('/api/v1/staff/'+member.id,{method:'PATCH',body:JSON.stringify(patch)});await loadStaff();notice.value='Staff access updated.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to update staff access.'}
 finally{busy.value=false}
}
async function revokeInvitation(inv:Invitation){
 if(!window.confirm('Revoke the invitation for '+inv.email+'?'))return
 busy.value=true
 try{await api('/api/v1/staff/invitations/'+inv.id,{method:'DELETE'});await loadStaff();notice.value='Invitation revoked.'}
 catch(e){error.value=e instanceof Error?e.message:'Unable to revoke invitation.'}
 finally{busy.value=false}
}
async function loadPermissionMatrix(){
 try{const r=await api<{matrix:PermissionMatrix;editable:boolean}>('/api/v1/permissions');permissionMatrix.value=r.matrix;permissionEditable.value=r.editable}
 catch(e){error.value=e instanceof Error?e.message:'Unable to load permissions.'}
}
async function saveRolePermissions(){
 if(!permissionEditable.value)return
 busy.value=true;error.value=''
 try{
  const selected=permissionMatrix.value[selectedRole.value]||{}
  const data=Object.fromEntries(Object.entries(selected).map(([key,value])=>[key,value.allowed]))
  const r=await api<{matrix:PermissionMatrix}>('/api/v1/permissions',{method:'PUT',body:JSON.stringify({role:selectedRole.value,permissions:data})})
  permissionMatrix.value=r.matrix;notice.value='Permissions saved for '+selectedRole.value+'.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to save permissions.'}
 finally{busy.value=false}
}
function go(label:string){active.value=label;error.value='';notice.value='';if(label==='Permissions')loadPermissionMatrix()}
function startAccept(){
 const params=new URLSearchParams(window.location.search)
 const resetToken=params.get('reset_token')
 const resetEmail=params.get('email')
 if(resetToken){
  mode.value='reset'
  resetForm.value={token:resetToken,email:resetEmail||'',password:'',password_confirmation:''}
  forgotEmail.value=resetEmail||''
  return
 }
 const invitationToken=params.get('token')
 if(invitationToken){mode.value='accept';acceptForm.value.token=invitationToken}
}
async function requestPasswordReset(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/forgot',{method:'POST',body:JSON.stringify({email:forgotEmail.value})})
  notice.value='If a Paydock account exists for that email, a password reset link has been sent. Please check your inbox.'
 }catch(e){error.value=e instanceof Error?e.message:'Unable to request a reset link.'}
 finally{busy.value=false}
}
async function resetPassword(){
 busy.value=true;error.value='';notice.value=''
 try{
  await api('/api/v1/password/reset',{method:'POST',body:JSON.stringify(resetForm.value)})
  login.value.email=resetForm.value.email
  resetForm.value.password='';resetForm.value.password_confirmation=''
  mode.value='login'
  notice.value='Your password has been changed successfully. Sign in with your new password.'
  window.history.replaceState({},'',window.location.pathname)
 }catch(e){error.value=e instanceof Error?e.message:'Unable to reset your password.'}
 finally{busy.value=false}
}
async function acceptInvitation(){
 busy.value=true;error.value=''
 try{await api('/api/v1/invitations/accept',{method:'POST',body:JSON.stringify(acceptForm.value)});notice.value='Invitation accepted. You can now sign in.';mode.value='login';login.value.email='';window.history.replaceState({},'',window.location.pathname)}
 catch(e){error.value=e instanceof Error?e.message:'Unable to accept invitation.'}
 finally{busy.value=false}
}
onMounted(()=>{startAccept();refresh()})
</script>
<template>
<div v-if="loading" class="loading-screen"><div class="brand-mark">P</div><span>Loading Paydock…</span></div>
<div v-else-if="!user" class="auth-shell"><div class="auth-brand"><img src="/paydock-logo-dark.svg" alt="Paydock by DOS"/><span>RETAIL MANAGEMENT, SIMPLIFIED.</span></div><section class="auth-card"><div class="auth-kicker"><i/> PAYDOCK WORKSPACE</div><h1>{{mode==='register'?'Create your business':mode==='accept'?'Accept invitation':mode==='forgot'?'Reset your password':mode==='reset'?'Choose a new password':'Welcome back'}}<b>.</b></h1><p>{{mode==='register'?'Set up your business account and first branch.':mode==='accept'?'Create your password to join the business workspace.':mode==='forgot'?'Enter the email address associated with your Paydock account.':mode==='reset'?'Create a new password for your Paydock account.':'Sign in to manage your business.'}}</p><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success">{{notice}}</div>
<form v-if="mode==='accept'" @submit.prevent="acceptInvitation"><label>New password<input v-model="acceptForm.password" type="password" minlength="10" required autocomplete="new-password"/></label><label>Confirm password<input v-model="acceptForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password"/></label><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':'Accept invitation'}} <Check :size="16"/></button></form>
<form v-else-if="mode==='forgot'" @submit.prevent="requestPasswordReset"><label>Email address<input v-model="forgotEmail" type="email" required autocomplete="email" placeholder="you@business.com"/></label><button class="primary-button full" :disabled="busy">{{busy?'Sending…':'Email me a reset link'}} <ArrowUpRight :size="16"/></button></form>
<form v-else-if="mode==='reset'" @submit.prevent="resetPassword"><label>Email address<input v-model="resetForm.email" type="email" required readonly autocomplete="username"/></label><label>New password<input v-model="resetForm.password" type="password" minlength="10" required autocomplete="new-password" placeholder="At least 10 characters"/></label><label>Confirm new password<input v-model="resetForm.password_confirmation" type="password" minlength="10" required autocomplete="new-password" placeholder="Enter your new password again"/></label><button class="primary-button full" :disabled="busy">{{busy?'Updating password…':'Save new password'}} <Check :size="16"/></button><p class="auth-hint">For security, this reset link can only be used once and may expire.</p></form>
<form v-else @submit.prevent="authenticate"><template v-if="mode==='register'"><label>Your name<input v-model="reg.name" required autocomplete="name"/></label><label>Business name<input v-model="reg.business_name" required/></label></template><label>Email address<input v-model="authEmail" type="email" required autocomplete="email"/></label><label>Password<input v-model="authPassword" type="password" required :minlength="mode==='register'?10:undefined" autocomplete="current-password"/></label><button v-if="mode==='login'" type="button" class="text-link forgot-link" @click="forgotEmail=login.email;mode='forgot';error='';notice=''">Forgot your password?</button><label v-if="mode==='register'">Confirm password<input v-model="reg.password_confirmation" type="password" required minlength="10"/></label><div v-if="mode==='register'" class="form-grid"><label>Country<select v-model="reg.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="reg.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label></div><button class="primary-button full" :disabled="busy">{{busy?'Please wait…':mode==='register'?'Create business workspace':'Sign in'}} <ArrowUpRight :size="16"/></button></form>
<div v-if="mode==='forgot'||mode==='reset'" class="auth-switch"><button @click="mode='login';error='';notice=''">Back to sign in</button><span v-if="mode==='reset'"> · </span><button v-if="mode==='reset'" @click="mode='forgot';forgotEmail=resetForm.email;error='';notice=''">Request a new link</button></div><div v-else-if="mode!=='accept'" class="auth-switch">{{mode==='register'?'Already registered?':'New to Paydock?'}} <button @click="mode=mode==='register'?'login':'register';error='';notice=''">{{mode==='register'?'Sign in':'Create an account'}}</button></div></section><footer class="auth-footer">© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</footer></div>
<div v-else class="app-shell"><aside class="sidebar"><div class="brand"><img class="brand-logo" src="/paydock-mark.svg" alt="Paydock"/><div class="brand-copy"><strong>paydock</strong><span>BY DOS · DIGITAL ORIGIN STUDIOS</span></div></div><div class="business-switch"><div class="business-icon"><Building2 :size="17"/></div><div class="business-copy"><strong>{{business?.name}}</strong><span>{{branches.length}} branches</span></div><ChevronDown :size="15"/></div><div class="nav-section"><p class="nav-heading">WORKSPACE</p><button v-for="n in nav.slice(0,4)" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">MANAGE</p><button v-for="n in visibleManage" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span><small v-if="n.soon">SOON</small></button></div><div class="nav-section"><p class="nav-heading">SYSTEM</p><button v-for="n in visibleSystem" :key="n.label" class="nav-item" :class="{active:active===n.label}" @click="go(n.label)"><component :is="n.icon" :size="18"/><span>{{n.label}}</span></button></div><div class="sidebar-bottom"><div class="secure-note"><ShieldCheck :size="17"/><span>Business workspace<br/><b>Secure foundation</b></span></div><div class="profile"><div class="avatar">{{user.name.slice(0,1)}}</div><div><strong>{{user.name}}</strong><span>{{user.role}}</span></div><button @click="signout" aria-label="Sign out"><LogOut :size="16"/></button></div></div></aside>
<main class="main-area"><header class="topbar"><div class="breadcrumbs">Workspace <span>/</span><strong>{{active}}</strong></div><div class="top-actions"><button class="icon-button"><Bell :size="18"/></button><div class="top-avatar">{{user.name.slice(0,1)}}</div></div></header><div class="content"><div v-if="error" class="alert error">{{error}}</div><div v-if="notice" class="alert success"><Check :size="15"/>{{notice}}<button @click="notice=''"><X :size="14"/></button></div>
<template v-if="active==='Overview'"><div class="welcome-row"><div><div class="eyebrow"><i/> YOUR BUSINESS, IN ONE PLACE</div><h1>{{greeting}}<b>.</b></h1><p>Your Paydock workspace is ready. Let's get your business trading.</p></div><button class="primary-button" @click="go('Settings')"><Settings2 :size="16"/> Business settings</button></div><div class="setup-banner"><div class="setup-icon"><ShieldCheck :size="21"/></div><div class="setup-text"><strong>Welcome to Paydock, {{user.name.split(' ')[0]}}</strong><span>Your business account and main branch have been created. Add locations and configure your business preferences.</span></div><button class="banner-action" @click="go('Branches')">Manage branches <ArrowUpRight :size="15"/></button></div><div class="section-title"><div><h2>Business overview</h2><p>A snapshot of your workspace activity</p></div><span class="date-filter">Today</span></div><div class="metric-grid"><article class="metric-card"><span>Gross sales</span><strong>£0.00</strong><small>Sales will appear here</small></article><article class="metric-card"><span>Orders</span><strong>0</strong><small>No orders recorded yet</small></article><article class="metric-card"><span>Branches</span><strong>{{branches.length}}</strong><small>Trading locations</small></article><article class="metric-card"><span>Team members</span><strong>{{staff.length||1}}</strong><small>Staff accounts</small></article></div><div class="lower-grid"><section class="panel"><div class="panel-heading"><div><h3>Recent activity</h3><p>Your latest business activity</p></div></div><div class="empty-state"><Activity :size="23"/><strong>No activity yet</strong><span>Sales and stock activity will appear here when trading starts.</span></div></section><section class="panel"><div class="panel-heading"><div><h3>Getting started</h3><p>Business setup checklist</p></div><span>2 of 4</span></div><div class="progress-track"><span style="width:50%"/></div><div class="check-row done"><Check :size="16"/> Business account created</div><div class="check-row done"><Check :size="16"/> Main branch created</div><div class="check-row" @click="go('Branches')">3. Add more branches <ArrowUpRight :size="15"/></div><div class="check-row" @click="go('Settings')">4. Confirm preferences <ArrowUpRight :size="15"/></div></section></div></template>
<template v-else-if="active==='Branches'"><div class="page-heading"><div><div class="eyebrow">BUSINESS MANAGEMENT</div><h1>Branches<b>.</b></h1><p>Manage your business locations and trading details.</p></div><button v-if="can('branches.manage')" class="primary-button" @click="showBranch=!showBranch"><Plus :size="16"/> Add branch</button></div><section v-if="showBranch" class="panel form-panel"><div class="panel-heading"><div><h3>Create a branch</h3><p>Add another trading location.</p></div><button class="icon-button" @click="showBranch=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="addBranch"><div class="form-grid"><label>Branch name<input v-model="branch.name" required/></label><label>Branch code<input v-model="branch.code" required maxlength="32"/></label><label>City<input v-model="branch.city"/></label><label>Country<select v-model="branch.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option></select></label></div><button class="primary-button" :disabled="busy">Create branch</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Your locations</h3><p>{{branches.length}} registered branches</p></div></div><article v-for="b in branches" :key="b.id" class="branch-row"><div class="branch-icon"><MapPin :size="18"/></div><div class="branch-info"><strong>{{b.name}}</strong><span>{{b.code}} · {{b.city||'Location not specified'}} · {{b.country_code}}</span></div><span class="status-pill" :class="{inactive:!b.is_active}">{{b.is_active?'Active':'Inactive'}}</span></article></section></template>
<template v-else-if="active==='Staff'"><div class="page-heading"><div><div class="eyebrow">TEAM & ACCESS CONTROL</div><h1>Staff management<b>.</b></h1><p>Invite your team, assign roles and control access to business locations.</p></div><button v-if="can('staff.invite')" class="primary-button" @click="showInvite=!showInvite"><Plus :size="16"/> Invite staff</button></div><section v-if="showInvite" class="panel form-panel"><div class="panel-heading"><div><h3>Invite a team member</h3><p>They will receive a secure invitation by email.</p></div><button class="icon-button" @click="showInvite=false"><X :size="15"/></button></div><form class="settings-form" @submit.prevent="inviteStaff"><div class="form-grid"><label>Full name<input v-model="inviteForm.name" required/></label><label>Email address<input v-model="inviteForm.email" type="email" required/></label><label>Role<select v-model="inviteForm.role"><option value="manager" v-if="user.role!=='manager'">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option><option v-if="user.role==='owner'" value="admin">Administrator</option></select></label><label>Initial branch<select v-model="inviteForm.branch_id"><option value="">No branch restriction</option><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label></div><button class="primary-button" :disabled="busy">{{busy?'Sending…':'Send invitation'}}</button></form></section><section class="panel table-panel"><div class="panel-heading"><div><h3>Team members</h3><p>{{staff.length}} accounts in this business</p></div></div><div v-if="staff.length" class="staff-table"><article v-for="member in staff" :key="member.id" class="staff-row"><div class="staff-person"><div class="avatar">{{member.name.slice(0,1)}}</div><div><strong>{{member.name}}</strong><span>{{member.email}}</span></div></div><label v-if="canManageMember(member)" class="compact-field">Role<select :value="member.role" @change="updateStaff(member,{role:($event.target as HTMLSelectElement).value})"><option value="admin" v-if="user.role==='owner'">Administrator</option><option value="manager">Manager</option><option value="cashier">Cashier</option><option value="staff">Staff</option></select></label><span v-else class="role-chip">{{member.role}}</span><label v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="compact-field">Branches<select multiple :value="member.branches.map(b=>String(b.id))" @change="updateStaff(member,{branch_ids:Array.from(($event.target as HTMLSelectElement).selectedOptions).map(o=>Number(o.value))})"><option v-for="b in branches" :key="b.id" :value="String(b.id)">{{b.name}}</option></select></label><div v-else class="branch-tags"><span v-for="b in member.branches" :key="b.id">{{b.code}}</span><small v-if="!member.branches.length">All branches</small></div><button v-if="can('staff.manage')&&member.role!=='owner'&&member.id!==user.id" class="status-toggle" :class="{off:!member.is_active}" @click="updateStaff(member,{is_active:!member.is_active})">{{member.is_active?'Active':'Disabled'}}</button><span v-else class="status-pill" :class="{inactive:!member.is_active}">{{member.is_active?'Active':'Inactive'}}</span></article></div><div v-else class="empty-state"><Users :size="24"/><strong>No team members found</strong><span>Invite your first employee to share access to Paydock.</span></div></section><section v-if="invitations.length" class="panel table-panel"><div class="panel-heading"><div><h3>Pending invitations</h3><p>{{invitations.length}} invitations awaiting acceptance</p></div></div><article v-for="inv in invitations" :key="inv.id" class="branch-row"><div class="branch-icon"><Mail :size="18"/></div><div class="branch-info"><strong>{{inv.name}}</strong><span>{{inv.email}} · {{inv.role}} · Expires {{new Date(inv.expires_at).toLocaleDateString()}}</span></div><button v-if="can('staff.manage')" class="text-danger" @click="revokeInvitation(inv)">Revoke</button><span v-else class="status-pill">Pending</span></article></section><div v-if="!can('staff.invite')" class="permission-note"><LockKeyhole :size="16"/> Your role allows you to view the team, but not invite or modify staff access.</div></template>
<template v-else-if="active==='Permissions'"><div class="page-heading"><div><div class="eyebrow">ACCESS GOVERNANCE</div><h1>Role permissions<b>.</b></h1><p>Choose what each role can access across this business.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Permission matrix</h3><p>Changes apply to all members assigned to the selected role.</p></div><span class="role-chip">Owner has full access</span></div><div class="role-tabs"><button v-for="role in permissionRoles" :key="role" :class="{selected:selectedRole===role}" @click="selectedRole=role">{{role}}</button></div><div class="permission-list"><label v-for="(item,key) in permissionMatrix[selectedRole]" :key="key" class="permission-row"><span><strong>{{item.label}}</strong><small>{{key}}</small></span><input type="checkbox" v-model="item.allowed" :disabled="!permissionEditable"/></label></div><div class="form-actions"><span v-if="!permissionEditable" class="muted-note">Only the business owner can change role permissions.</span><button v-if="permissionEditable" class="primary-button" :disabled="busy" @click="saveRolePermissions">{{busy?'Saving…':'Save permissions'}}</button></div></section></template>
<template v-else-if="active==='Settings'"><div class="page-heading"><div><div class="eyebrow">WORKSPACE CONFIGURATION</div><h1>Business settings<b>.</b></h1><p>Manage your business identity and regional preferences.</p></div></div><section class="panel form-panel"><div class="panel-heading"><div><h3>Business details</h3><p>These details are used throughout Paydock.</p></div></div><form class="settings-form" @submit.prevent="saveSettings"><div class="form-grid"><label>Business name<input v-model="settings.name" required/></label><label>Legal name<input v-model="settings.legal_name"/></label><label>Business email<input v-model="settings.email" type="email"/></label><label>Phone<input v-model="settings.phone"/></label><label>Country<select v-model="settings.country_code"><option value="GB">United Kingdom</option><option value="US">United States</option><option value="IE">Ireland</option><option value="AU">Australia</option><option value="CA">Canada</option></select></label><label>Currency<select v-model="settings.currency"><option>GBP</option><option>USD</option><option>EUR</option><option>AUD</option><option>CAD</option></select></label><label>Timezone<input v-model="settings.timezone" required/></label></div><button class="primary-button" :disabled="busy">Save business details</button></form></section><section class="panel account-panel"><h3>Your account</h3><p>{{user.email}} · {{user.role}}</p></section></template>
<template v-else><div class="page-heading"><div class="eyebrow">COMING IN A FUTURE PHASE</div><h1>{{active}}<b>.</b></h1><p>This module will be enabled as Paydock development progresses.</p></div><section class="panel coming-panel"><ShoppingBag :size="25"/><h3>{{active}} is coming soon</h3><p>We're completing the business foundation before enabling this module.</p></section></template>
<footer class="footer"><span>© {{new Date().getFullYear()}} Paydock by DOS — Digital Origin Studios</span><span>Phase 1 · Foundation</span></footer></div></main></div>
</template>
