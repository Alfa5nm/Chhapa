# Sprint 2 team guide

| Member | Feature | GitHub status |
| --- | --- | --- |
| [1. Jarif Ihtisum Khan](member-01-whiteboard/README.md) | F23 Design whiteboard | On team `main` |
| [2. Rubab Sazda](member-02-artwork-palettes/README.md) | F05 Artwork versioning and F24 palettes | On team `main` |
| [3. Al Faridul Karim](member-03-mockup/README.md) | F21 3D mockup and printable areas | Verified on the local F21 branch |
| [4. Kazi Saleh Ahmed Nuren](member-04-prepress/README.md) | F06 Preflight, F07 proof approval, and F25 design feedback | Planned interface, absent from team `main` |

GitHub status checked on 14 December 2026. The team guide listed two possible members for the last two roles. Al Faridul confirmed Member 3, which leaves Kazi Saleh in Member 4.

## How the features connect

1. **Shared foundation.** A catalogue [product variant](../../app/Models/ProductVariant.php) identifies the print option. An [order item](../../app/Models/OrderItem.php) retains that variant and belongs to an order. [OrderPolicy](../../app/Policies/OrderPolicy.php) checks access to the order.
2. **Design.** Member 1 uses Member 3's printable-area dimensions to size new whiteboards for supported variants. Member 2's assets and palettes can be applied to the design.
3. **Snapshot.** Member 2 saves each exported or uploaded artwork file as its own [ArtworkVersion](../../app/Models/ArtworkVersion.php). A version can belong to a design project, an order item, or both.
4. **Mockup.** Member 3 loads the authorized version. If attached to an order item, its variant supplies the printable area. Otherwise, the viewer uses the design project's variant. Placement belongs to that artwork version and area.
5. **Prepress.** Member 4's planned review uses the order and exact artwork version, with Member 3's bounds and mockup available during proof review. A new version needs its own approval.

## Shared entry points

The root [route file](../../routes/web.php) registers the feature routes inside the authenticated group. [Migrations](../../database/migrations/) run in filename order. The [demo seeder](../../database/seeders/DatabaseSeeder.php) loads the sample catalogue and accounts. Run `composer test` for all features together before combining the team branches.
