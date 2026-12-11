import 'package:flutter/material.dart';
import 'package:invo/shared/domain/constants/global_variables.dart';
import 'package:invo/shared/utils/local_storage/local_storage_service.dart';

/// A single Spatie permission the mobile app actually gates a feature on.
/// The [slug] must match the backend permission name exactly (see the
/// EnsureMobilePermission middleware in routes/api_v1.php). [group] and [icon]
/// drive the grouped "My Permissions" screen.
@immutable
class MobilePermission {
  const MobilePermission({
    required this.slug,
    required this.label,
    required this.description,
    required this.group,
    required this.icon,
  });

  final String slug;
  final String label;
  final String description;
  final String group;
  final IconData icon;
}

/// Canonical permission slugs referenced by the app — router guards, the
/// dashboard/profile day-session actions, and the "My Permissions" list — so
/// each string lives in one place. Note: not every slug is enforced by the app
/// yet. The `sale.*` CRUD slugs are surfaced on the permissions screen for
/// visibility, but the mobile POS sale endpoints are currently ungated (see the
/// `sale` prefix group in routes/api_v1.php).
abstract final class PermissionSlug {
  static const report = 'report.sale item';
  static const daySession = 'day session.create';
  static const daySessionPrint = 'day session.print';
  static const saleCreate = 'sale.create';
  static const saleView = 'sale.view';
  static const saleEdit = 'sale.edit';
  static const saleDelete = 'sale.delete';
  // Pick any staff member on a ticket or line; without it the POS staff
  // selector is locked to the signed-in user (see StylistCubit.canChoose).
  static const saleChangeEmployee = 'sale.mobile change employee';
  static const saleReturnView = 'sales return.view';
  static const saleReturnCreate = 'sales return.create';
  static const saleReturnEdit = 'sales return.edit';
  static const stockCheck = 'inventory.stock check';
  // Stock Transfer: see transfers, raise one (send or request), and approve /
  // confirm receipt / reject for the working branch.
  static const transferView = 'inventory transfer.view';
  static const transferCreate = 'inventory transfer.create';
  static const transferApprove = 'inventory transfer.approve';
  // Salon appointment calendar: see it, book, and change status / add
  // services. Without `view all` an employee sees only their own bookings,
  // with no client phone numbers or prices (the server enforces it).
  static const appointmentView = 'appointment.view';
  static const appointmentViewAll = 'appointment.view all';
  static const appointmentCreate = 'appointment.create';
  static const appointmentEdit = 'appointment.edit';
  static const studentCardAssign = 'student card.assign';
  // The Students page (list → student → statement), and recording a top-up
  // (add) or deduction (refund) on a card from it.
  static const studentView = 'student.view';
  // Add / edit / delete a student — the web student form and list permissions.
  static const studentCreate = 'student.create';
  static const studentEdit = 'student.edit';
  static const studentDelete = 'student.delete';
  // The public registration form's inbox: see it, and approve / reject.
  static const studentRegistrationView = 'student registration.view';
  static const studentRegistrationApprove = 'student registration.approve';
  static const studentTopupCreate = 'student topup.create';
  static const studentTopupRefund = 'student topup.refund';
  static const studentTopupView = 'student topup.view';
  // Reports ▸ Recharges: everyone's card top-ups (the web Student Recharge
  // report). Without it, the top-up permissions show only your own entries.
  static const studentRechargeReport = 'report.student recharge';
  // Reports ▸ Wallet: every student's card balance and its Excel sheet (the
  // web Student Wallet report).
  static const studentWalletReport = 'report.student wallet';
  // Same gate as the web Settings page — editing the shared Sale
  // Configuration (printer & receipt options) from the app.
  static const settings = 'configuration.settings';
  // Issue and print queue tokens (Token screen + its settings).
  static const tokenIssue = 'sale.queue token';
  // Settings → Catalog: the web Product and Service module permissions.
  static const productView = 'product.view';
  static const productCreate = 'product.create';
  static const productEdit = 'product.edit';
  static const productDelete = 'product.delete';
  static const serviceView = 'service.view';
  static const serviceCreate = 'service.create';
  static const serviceEdit = 'service.edit';
  static const serviceDelete = 'service.delete';
}

/// The permissions surfaced on the "My Permissions" screen, grouped by module
/// so staff can see their access — and the exact backend permission name — at a
/// glance. Most rows are gated by the app (router / dashboard / module guards);
/// the "Sales" rows mirror the web Sale CRUD permissions for visibility (the
/// mobile POS sale endpoints are not yet gated on them, see routes/api_v1.php).
const mobilePermissions = <MobilePermission>[
  // Sales — core POS actions. Shown for visibility; see the note above.
  MobilePermission(
    slug: PermissionSlug.saleCreate,
    label: 'Create Sale',
    description: 'Ring up and save a new sale',
    group: 'Sales',
    icon: Icons.add_shopping_cart,
  ),
  MobilePermission(
    slug: PermissionSlug.saleView,
    label: 'View Sales',
    description: 'Open the sales list and invoices',
    group: 'Sales',
    icon: Icons.receipt_long,
  ),
  MobilePermission(
    slug: PermissionSlug.saleEdit,
    label: 'Edit Sale',
    description: 'Modify an existing sale',
    group: 'Sales',
    icon: Icons.edit_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.saleDelete,
    label: 'Delete Sale',
    description: 'Remove a sale',
    group: 'Sales',
    icon: Icons.delete_outline,
  ),
  MobilePermission(
    slug: PermissionSlug.saleChangeEmployee,
    label: 'Change Employee',
    description: 'Assign any staff member on a sale',
    group: 'Sales',
    icon: Icons.badge_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.report,
    label: 'Reports',
    description: 'Itemwise & staff sales reports',
    group: 'Administration',
    icon: Icons.bar_chart,
  ),
  MobilePermission(
    slug: PermissionSlug.daySession,
    label: 'Day Session',
    description: 'Open and close the branch day',
    group: 'Administration',
    icon: Icons.event_available_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.daySessionPrint,
    label: 'Day Session Report',
    description: 'Print or share a session\'s sale bill report',
    group: 'Administration',
    icon: Icons.receipt_long_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.saleReturnView,
    label: 'Sale Returns',
    description: 'View the returns list',
    group: 'Sale Returns',
    icon: Icons.assignment_return_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.saleReturnCreate,
    label: 'Create Return',
    description: 'Raise a return on an invoice',
    group: 'Sale Returns',
    icon: Icons.add,
  ),
  MobilePermission(
    slug: PermissionSlug.saleReturnEdit,
    label: 'Edit Return',
    description: 'Modify an existing return',
    group: 'Sale Returns',
    icon: Icons.edit_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.stockCheck,
    label: 'Stock Check',
    description: 'Count physical stock & reconcile inventory',
    group: 'Inventory',
    icon: Icons.fact_check_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.transferView,
    label: 'Stock Transfers',
    description: 'See transfers and stock requests of your branch',
    group: 'Inventory',
    icon: Icons.swap_horiz_rounded,
  ),
  MobilePermission(
    slug: PermissionSlug.transferCreate,
    label: 'Send / Request Stock',
    description: 'Send stock to, or request it from, another branch',
    group: 'Inventory',
    icon: Icons.send_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.transferApprove,
    label: 'Approve Transfers',
    description: 'Approve, confirm receipt of, or reject transfers',
    group: 'Inventory',
    icon: Icons.verified_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.appointmentView,
    label: 'Appointments',
    description: 'Open the salon appointment calendar',
    group: 'Appointments',
    icon: Icons.calendar_month_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.appointmentViewAll,
    label: 'All Staff Appointments',
    description: "See every stylist's bookings, client phones and prices — not just your own",
    group: 'Appointments',
    icon: Icons.groups_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.appointmentCreate,
    label: 'Book Appointment',
    description: 'Book a client in for one or more services',
    group: 'Appointments',
    icon: Icons.event_available_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.appointmentEdit,
    label: 'Update Appointment',
    description: 'Confirm, finish or cancel a booking and add services',
    group: 'Appointments',
    icon: Icons.edit_calendar_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.tokenIssue,
    label: 'Queue Tokens',
    description: 'Issue and print queue token slips',
    group: 'Sales',
    icon: Icons.confirmation_number_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentView,
    label: 'Students',
    description: 'Open the students list, card balances and statements',
    group: 'Students',
    icon: Icons.school_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentCreate,
    label: 'Add Student',
    description: 'Enrol a new student with their parents',
    group: 'Students',
    icon: Icons.person_add_alt_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentEdit,
    label: 'Edit Student',
    description: 'Change a student\'s details, class, status or parents',
    group: 'Students',
    icon: Icons.edit_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentDelete,
    label: 'Delete Student',
    description: 'Remove a student enrolled by mistake',
    group: 'Students',
    icon: Icons.delete_outline,
  ),
  MobilePermission(
    slug: PermissionSlug.studentRegistrationView,
    label: 'Registrations',
    description: 'See families waiting from the registration form',
    group: 'Students',
    icon: Icons.how_to_reg_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentRegistrationApprove,
    label: 'Approve Registrations',
    description: 'Approve or reject a family\'s registration',
    group: 'Students',
    icon: Icons.task_alt_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentCardAssign,
    label: 'Link Student Card',
    description: 'Link a new or replacement card to a student',
    group: 'Students',
    icon: Icons.nfc,
  ),
  MobilePermission(
    slug: PermissionSlug.studentTopupCreate,
    label: 'Top Up Card',
    description: 'Record money paid onto a student card',
    group: 'Students',
    icon: Icons.add_card_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentTopupRefund,
    label: 'Deduct From Card',
    description: 'Take money back off a student card',
    group: 'Students',
    icon: Icons.remove_circle_outline,
  ),
  MobilePermission(
    slug: PermissionSlug.studentRechargeReport,
    label: 'All Card Recharges',
    description: "Reports ▸ Recharges shows every user's top-ups, not just your own",
    group: 'Students',
    icon: Icons.account_balance_wallet_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.studentWalletReport,
    label: 'Student Wallet Report',
    description: 'Reports ▸ Wallet: every card balance, exported to Excel',
    group: 'Students',
    icon: Icons.savings_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.settings,
    label: 'Sale Configuration',
    description: 'Change the printer & receipt settings and product configuration',
    group: 'Administration',
    icon: Icons.print_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.productView,
    label: 'Products',
    description: 'Open the product list',
    group: 'Catalog',
    icon: Icons.inventory_2_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.productCreate,
    label: 'Add Product',
    description: 'Create products and add their photos',
    group: 'Catalog',
    icon: Icons.add_box_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.productEdit,
    label: 'Edit Product',
    description: 'Change a product and its photos',
    group: 'Catalog',
    icon: Icons.edit_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.productDelete,
    label: 'Delete Product',
    description: 'Remove a product that was never sold or bought',
    group: 'Catalog',
    icon: Icons.delete_outline,
  ),
  MobilePermission(
    slug: PermissionSlug.serviceView,
    label: 'Services',
    description: 'Open the service list',
    group: 'Catalog',
    icon: Icons.content_cut,
  ),
  MobilePermission(
    slug: PermissionSlug.serviceCreate,
    label: 'Add Service',
    description: 'Create services and add their photos',
    group: 'Catalog',
    icon: Icons.add_box_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.serviceEdit,
    label: 'Edit Service',
    description: 'Change a service and its photos',
    group: 'Catalog',
    icon: Icons.edit_outlined,
  ),
  MobilePermission(
    slug: PermissionSlug.serviceDelete,
    label: 'Delete Service',
    description: 'Remove a service that was never sold',
    group: 'Catalog',
    icon: Icons.delete_outline,
  ),
];

/// [mobilePermissions] as this business sees them: the Students group only on a
/// School Module tenant, where those features exist at all.
List<MobilePermission> get shownMobilePermissions {
  final school = serviceLocator.isRegistered<LocalStorageService>() && serviceLocator<LocalStorageService>().schoolEnabled;
  return school ? mobilePermissions : [for (final m in mobilePermissions) if (m.group != 'Students') m];
}
