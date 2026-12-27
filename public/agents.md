# EU VAT Info — Agent Discovery

> Machine-readable guide for AI agents to discover and use EU VAT Info capabilities.

## Overview

EU VAT Info (`eu-vat.info`) provides free VAT data for the 27 EU member states and five other European countries.
No API key or account is needed for the endpoints on this page.

## MCP Server (Recommended)

Connect via the Model Context Protocol for structured tool access:

```json
{
  "mcpServers": {
    "eu-vat-info": {
      "type": "http",
      "url": "https://eu-vat.info/api/mcp"
    }
  }
}
```

### Tools

| Tool | Description |
|------|-------------|
| `get_all_vat_rates` | Current VAT rates of every country |
| `get_country_vat_rate` | One country's rates, VAT number format and standard rate history |
| `get_vat_rates_by_category` | Rates by category of goods and services |
| `calculate_vat` | Add or remove VAT, also at the standard rate of a given day |
| `get_vat_treatment` | Which country's VAT applies to a sale and who pays it |
| `compare_vat_rates` | Rates of two to ten countries side by side |
| `prepare_oss_return` | Taxable amount and VAT per country and rate for an OSS return |
| `get_vat_rate_changes` | Recorded and upcoming rate changes |
| `validate_vat_number` | Check an EU VAT number against the VIES database |

The server's `tools/list` answer has the full input schemas. Guide: https://eu-vat.info/mcp-server

## REST API

Use the versioned API under `/api/v1` for new integrations. Its endpoints are described by the OpenAPI 3.1 document at https://eu-vat.info/api/v1/openapi.json.

Unversioned endpoints:

| Method | Endpoint | Description |
|--------|----------|-------------|
| GET | `/api/countries` | All countries with VAT rates (cached 600s) |
| GET | `/api/countries/{slug}` | Single country VAT data |
| GET | `/api/llm/vat-rates` | Compact JSON optimised for LLM context |
| GET | `/api/vat-changes` | Up to 100 recorded and upcoming rate changes, newest first |
| POST | `/api/vat/validation/validate` | Validate a single VAT number via VIES |
| POST | `/api/vat/validation/batch` | Batch validate up to 10 VAT numbers |
| GET | `/api/vat/validation/health` | VIES validation service health check |

## Discovery Endpoints

| Path | Format | Description |
|------|--------|-------------|
| `/.well-known/agent-skills` | JSON | Agent skills index with all capabilities |
| `/.well-known/agent-skills/vat-rates/SKILL.md` | Markdown | Detailed VAT rates skill documentation |
| `/.well-known/agent-skills/vies-validation/SKILL.md` | Markdown | Detailed VIES validation skill documentation |
| `/.well-known/api-catalog` | JSON | RFC 9727 API catalog |
| `/.well-known/ai-catalog.json` | JSON | AI Catalog that points to the MCP server card |
| `/api/mcp/server-card` | JSON | MCP server card (SEP-2127) |
| `/.well-known/oauth-protected-resource` | JSON | RFC 9728 resource metadata |
| `/llms.txt` | Text | LLM-optimised site description |
| `/llms-full.txt` | Text | Full VAT rates table in Markdown |
| `/agents.md` | Markdown | This file |

## Authentication

None. No API keys or OAuth tokens.

## Rate Limits

Limits are per IP address and per minute:

| Requests | Limit |
|----------|-------|
| `/api/*` except `/api/mcp` | 120 |
| VAT number validation (`/api/vat/validation/validate`, `/api/vat/validation/batch`, `/api/v1/validate`) | 20 |
| `/api/mcp` | 120 |
| MCP tool `validate_vat_number` | 20 |

## Data Freshness

The rate dataset is synced every week, and the rates of the EU member states are then compared with the European Commission's database. `/api/countries` and `/api/v1/countries` cache their responses for up to 10 minutes.

## Source

- Website: https://eu-vat.info
- Repository: https://github.com/eimkasp/eu-vat-calculator-laravel
