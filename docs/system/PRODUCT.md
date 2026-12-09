# Product context

Status: maintained map of the code on `main`, last checked 2026-12-08. Start with [the system overview](OVERVIEW.md). The entity limit is described in [USER.md](USER.md#entity-limits), money in `rules/domain.md`; how a picked product becomes an invoice line is in [INVOICE.md](INVOICE.md#creating-and-updating-an-invoice).

The user's own catalogue of products with a price, currency, VAT rate and category, picked into invoice lines, and the product categories shared by all users. Composition root: `ProductServiceProvider`.

## Entities

| Entity | Table | Code |
|---|---|---|
| Product | `products`, owned by a user; `slug` unique per user; archived (`archived_at`), never deleted (D-050, point 20) | `App\Models\Product`, `ProductDTO`, `ProductId`, `ProductWriteData`, `ProductSearch`, `ProductSort`; ports `ProductDtoReadRepositoryInterface` and `ProductDtoWriteRepositoryInterface` (`EloquentProductDtoRepository`, mapper `EloquentProductMapper`) |
| Catalogue product | `products`, as an invoice line links them | port `CatalogProductReadRepositoryInterface` (`EloquentCatalogProductRepository`) |
| Product category | `product_categories` (reference data without an owner, the same for every user) | `App\Models\ProductCategory`; no DTO, no port |
| Invoice line | `issued_document_lines` | Invoice's entity, written with the invoice ([INVOICE.md](INVOICE.md#entities)) |

Values: `ProductName`, `ProductPrice` (a float, "Product prices are not `Money` on the write path" in [TECH_DEBT](../TECH_DEBT.md)); `ProductDTO::$price` is `Money`, the unit Shared's `Unit`. The VAT rate is a row of `taxes` (`App\Models\Tax`, the rates with slug `dph`).

## Use cases

Commands in `app/Application/Product/Commands/`, queries in `app/Application/Product/Queries/`. The frontend uses `Frontend\ProductController` (`frontend.products` and `frontend.product.*` routes) and the Livewire components in `app/Livewire/Product/`; the admin uses `Admin\ProductCrudController`.

| Use case | Frontend | Admin | Access | Limit, rate limit |
|---|---|---|---|---|
| `CreateProduct` | `store` (`allowed`, `throttle:create`) | `store` (`throttle:create`) | `product.create` with owner | products (capacity) |
| `UpdateProduct` | `update` (`allowed`) | `update` | `product.update` with owner | — |
| `ArchiveProduct`, `RestoreProduct` | `ProductList` (row actions; archiving is confirmed in a dialog, component `archive-dialog`) | `archive`, `restore` (`admin.products.archive`, `admin.products.restore`) | `product.archive`, `product.restore` | restore: products (capacity), the `create` rate limit |
| `GetProduct` | `show`, `ProductListSelect::selectProduct()` | — | `product.view` | — |
| `GetProductForEdit` | `edit` | — | `product.update` | — |
| `ListProducts` | `ProductList` (the products page, active or archived), `ProductListSelect` (the product picker of the invoice form) | Backpack's list operation, reading the model | `product.view` | — |

"With owner" is `Access::permissionWithOwner()` (`rules/permissions.md`). `CreateProductHandler` and `RestoreProductHandler` call `EntityLimit::assertCanCreate()` for `LimitedEntity::PRODUCT`; a product is a capacity limit, so archiving one frees a place and restoring takes one (D-047). The `create` rate limiter is registered in `RouteServiceProvider`; `ProductList::restore()` counts against it through `ThrottlesCreation`. No product is deleted: the image of an archived product stays.

The frontend picker `ProductListSelect` lists the owner's active products in the invoice's currency and leaves out those already on the invoice (`ProductSearch::$excluded` and `$currency`); `resources/js/invoice-item-manager.js` sends both through `resources/js/product-selector.js` when the picker opens. The picker opens before that filter arrives, so `selectProduct()` refuses an archived product and one in another currency than the one sent.

Product categories have no use cases: `Admin\ProductCategoryCrudController` writes them through the model, with the admin's `product_category.*` permissions; `ProductCategoryRequest` validates them.

## Creating and updating a product

| Step | Code |
|---|---|
| Form fields | `ProductFormFields` (shared trait; no unit field, "Products have no unit field" in [TECH_DEBT](../TECH_DEBT.md)), the category and tax choices from `ProductFormDataServiceInterface` (`ProductFormDataService`, cached 6 hours); views `resources/views/frontend/products/{create,edit}.blade.php`; the admin builds its own fields in `ProductCrudController`, with the owner as a field |
| Validation | `ProductRequest` (frontend), `Admin\ProductRequest`; both build on `ProductInput` (price above 0, currency from `Currency`, slug unique per owner, image size from `config/file_upload.php`, `product_image`) |
| Request to Command | `toWriteData()` of either request gives `ProductWriteData`; the owner is the signed-in user, in the admin the chosen `user_id` |
| Handler | `CreateProductHandler`, `UpdateProductHandler`; update refuses a product of another owner with `ProductNotFoundException`, as `ArchiveProductHandler` and `RestoreProductHandler` do |
| Domain | `ProductService`: `ProductCreationValidator` checks the name, price and currency and fills the defaults (slug from the name, CZK, `Unit` pieces) |
| Storage | `EloquentProductDtoRepository`: the owner comes from the scope, never from the data |

What the model still does on save: the image is stored by `Product`'s image mutator through `HasFileUploads`, inside the transaction ("Product images are stored inside the transaction" in [TECH_DEBT](../TECH_DEBT.md)); the slug comes from `Sluggable`.

Archiving sets `archived_at` (`ProductDtoWriteRepositoryInterface::archive()`), restoring clears it. The product list shows active or archived products, the admin list filters them by status and offers archive or restore on each row (`resources/views/admin/buttons/product_archive.blade.php`); neither offers a delete, and the `issued_document_lines` foreign key still restricts deleting a product a line refers to.

## Products on invoices

An invoice line keeps its own copy of the name, price, unit, VAT rate and currency, and `product_id` only as a link: changing or archiving a product never changes an existing invoice. Picking a product in the frontend form dispatches `product-selected` with these values from `ProductListSelect::selectProduct()`; `resources/js/invoice-item-manager.js` fills the line. Saving a draft checks that every linked product belongs to the invoice's owner and that a product the stored draft did not have is not archived (Invoice's `InvoiceProductSelection`, through `CatalogProductReadRepositoryInterface`); `ProductArchivedException` becomes a validation error of `invoice-products` (`ExceptionHandling`). "Copy to a new draft" (`CopyInvoiceHandler`) keeps the links of active products and drops those of archived ones. Corrective documents link no products. The invoice repository writes the lines with the invoice.

## Events

No Product use case publishes a domain event. `ProductObserver` publishes `FormDataChanged` (`products`) when a product is created or deleted, or its name, price or category changes; `ProductCategoryObserver` publishes it (`categories`) when a category is created, renamed or deleted. `InvalidateFormDataCache` then clears the cached form choices. The observers are "Move cache invalidation from observers to domain event handlers" in [TECH_DEBT](../TECH_DEBT.md).
