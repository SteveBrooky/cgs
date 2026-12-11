<?php
return [
'dashboard'=>['Dashboard',['sales','delivery','operations'],'Business overview'],
'sales'=>['Sales',['sales'],'Quotations, negotiated prices and manual orders'],
'customers'=>['Customers',['sales'],'Customer details and commercial arrangements'],
'products'=>['Products',['operations','sales'],'Catalogue, variants, bundles and pricing'],
'inventory'=>['Inventory',['operations','delivery'],'Stock balances, receipts and allocations'],
'procurement'=>['Procurement',['operations'],'Supplier and production orders'],
'delivery'=>['Delivery',['delivery','sales','operations'],'Fulfilment workspace, order readiness and release checks'],
'reports'=>['Reporting',['sales','operations','delivery'],'Sales, stock and fulfilment reporting'],
'users'=>['Users',['system_admin'],'Staff access and role assignments'],
'settings'=>['Settings',['system_admin'],'System configuration'],
'password'=>['My password',['sales','operations','delivery'],'Change your password'],
];
