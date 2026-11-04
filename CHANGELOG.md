# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Client of the Firmao REST API (`/svc/v1`) with HTTP Basic authentication, named connections and runtime credentials (`using()`).
- Resource groups for customers, contacts, customer groups, products, transactions (invoices), transaction entries,
  offers and orders, agreements, stock documents, tasks, projects, sales notes, sales opportunities, time entries,
  documents, mails and numbering series, plus generic `resourceOf()` and `request()`.
- Typed `final readonly` data objects with decimal-string money and `Europe/Warsaw` dates.
- Query builder for the `field(operator)=value` filter syntax, fluent resource queries and lazy pagination.
- Document creation from lines with calculated net, VAT and gross totals; VAT breakdown of document lines.
- PDF download of invoices, offers, orders and agreements; attachment upload.
- Typed exceptions for Firmao error bodies, read retries on 5xx, connection errors and HTTP 429, client-side throttling.
- Change synchronisation by modification date with events, `firmao:sync` and `firmao:check` commands.
