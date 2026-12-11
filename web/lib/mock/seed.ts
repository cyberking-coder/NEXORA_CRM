/**
 * Deterministic seed data for the NEXORA demo tenant. There is no backend yet; lib/api reads
 * and mutates this in-memory database. All timestamps are generated relative to `NOW` so the
 * demo always looks current.
 */
import type {
  Activity,
  ActivityType,
  AppNotification,
  Company,
  Contact,
  ContactStatus,
  Deal,
  DealStage,
  DocumentFile,
  Invoice,
  InvoiceStatus,
  LeadSource,
  LineItem,
  Payment,
  PaymentMethod,
  Priority,
  Task,
  TeamMember,
  Ticket,
} from "@/lib/types";
import { invoiceTotals } from "@/lib/types";

// ── Seeded PRNG ─────────────────────────────────────────────────────────────────────────
function mulberry32(seed: number) {
  let a = seed;
  return () => {
    a |= 0;
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}
const rand = mulberry32(20261210);
const int = (min: number, max: number) => Math.floor(rand() * (max - min + 1)) + min;
const pick = <T,>(arr: readonly T[]): T => arr[Math.floor(rand() * arr.length)];
function weighted<T>(entries: [T, number][]): T {
  const total = entries.reduce((s, [, w]) => s + w, 0);
  let r = rand() * total;
  for (const [v, w] of entries) {
    if ((r -= w) <= 0) return v;
  }
  return entries[entries.length - 1][0];
}
const roundTo = (n: number, step: number) => Math.round(n / step) * step;

export const NOW = Date.now();
const MIN = 60_000;
const HOUR = 60 * MIN;
const DAY = 24 * HOUR;
const iso = (ms: number) => new Date(ms).toISOString();

/** Start of the current IST month as a UTC timestamp. */
function istMonthStart(ms: number, monthOffset = 0) {
  const ist = new Date(ms + 5.5 * HOUR);
  const y = ist.getUTCFullYear();
  const m = ist.getUTCMonth() + monthOffset;
  return Date.UTC(y, m, 1) - 5.5 * HOUR;
}
/** A time during IST working hours on the given day offset. */
function workTime(dayOffset: number) {
  const ist = new Date(NOW + 5.5 * HOUR + dayOffset * DAY);
  const base = Date.UTC(ist.getUTCFullYear(), ist.getUTCMonth(), ist.getUTCDate()) - 5.5 * HOUR;
  return base + int(9 * 60 + 30, 19 * 60) * MIN;
}

// ── Team ────────────────────────────────────────────────────────────────────────────────
export const team: TeamMember[] = [
  { id: "u1", name: "Aarav Mehta", email: "aarav@nexora.in", role: "Owner", target: 900000 },
  { id: "u2", name: "Priya Sharma", email: "priya@nexora.in", role: "Sales manager", target: 1200000 },
  { id: "u3", name: "Rohan Iyer", email: "rohan@nexora.in", role: "Sales rep", target: 800000 },
  { id: "u4", name: "Sneha Kulkarni", email: "sneha@nexora.in", role: "Sales rep", target: 800000 },
  { id: "u5", name: "Vikram Singh", email: "vikram@nexora.in", role: "Sales rep", target: 700000 },
  { id: "u6", name: "Ananya Reddy", email: "ananya@nexora.in", role: "Accountant", target: 0 },
];
export const CURRENT_USER_ID = "u1";
const salesTeam = team.filter((m) => m.role !== "Accountant");

// ── Companies ───────────────────────────────────────────────────────────────────────────
const CITIES: [string, string, string][] = [
  ["Mumbai", "Maharashtra", "27"],
  ["Pune", "Maharashtra", "27"],
  ["Nagpur", "Maharashtra", "27"],
  ["Bengaluru", "Karnataka", "29"],
  ["Delhi", "Delhi", "07"],
  ["Ahmedabad", "Gujarat", "24"],
  ["Surat", "Gujarat", "24"],
  ["Chennai", "Tamil Nadu", "33"],
  ["Coimbatore", "Tamil Nadu", "33"],
  ["Hyderabad", "Telangana", "36"],
  ["Jaipur", "Rajasthan", "08"],
  ["Kolkata", "West Bengal", "19"],
  ["Kochi", "Kerala", "32"],
  ["Indore", "Madhya Pradesh", "23"],
  ["Lucknow", "Uttar Pradesh", "09"],
];
/** The NEXORA demo tenant is registered in Maharashtra. */
export const TENANT_STATE = "Maharashtra";

const COMPANY_NAMES: [string, string][] = [
  ["Shree Ganesh Textiles", "Textiles"],
  ["Kaveri Agro Foods", "Food and beverage"],
  ["Bluefin Logistics", "Logistics"],
  ["Nimbus Interiors", "Interior design"],
  ["Sahyadri Steel Works", "Manufacturing"],
  ["Lotus Dental Care", "Healthcare"],
  ["Indus Valley Realty", "Real estate"],
  ["Pinnacle Coaching Centre", "Education"],
  ["Saffron Spice Exports", "Exports"],
  ["Techwave Solutions", "IT services"],
  ["Greenleaf Organics", "Retail"],
  ["Marigold Hotels", "Hospitality"],
  ["Orbit Auto Components", "Automotive"],
  ["Sunrise Pharma Distributors", "Pharmaceuticals"],
  ["Coastal Seafoods", "Food and beverage"],
  ["Vedant Architects", "Architecture"],
  ["Aarna Jewellers", "Retail"],
  ["Tarang Media House", "Media"],
  ["Ojas Ayurveda", "Wellness"],
  ["Peacock Events", "Events"],
  ["Rangoli Handicrafts", "Handicrafts"],
  ["Krishna Packaging", "Manufacturing"],
  ["Mahalaxmi Traders", "Wholesale"],
  ["Northstar Fitness", "Fitness"],
  ["Silverline Electricals", "Electrical"],
  ["Ganga Cement Agencies", "Construction"],
  ["Monsoon Travel Co.", "Travel"],
  ["Vistara Furniture", "Furniture"],
  ["Ankur Seeds", "Agriculture"],
  ["Deccan Diagnostics", "Healthcare"],
  ["Sarthi Insurance Brokers", "Financial services"],
  ["Prism Print Studio", "Printing"],
  ["Kesar Sweets", "Food and beverage"],
  ["Zenith Polymers", "Manufacturing"],
  ["Harbor Cold Storage", "Logistics"],
  ["Amrut Dairy Farms", "Agriculture"],
  ["Navya Fashion", "Apparel"],
  ["Trident Security Services", "Security"],
  ["Indigo Tiles & Sanitary", "Building materials"],
  ["Apex Solar Systems", "Renewable energy"],
  ["Mysore Silk Emporium", "Retail"],
  ["Cloudnine Software", "IT services"],
  ["Rudra Engineering", "Engineering"],
  ["Shubh Labh Finance", "Financial services"],
  ["Little Steps Preschool", "Education"],
  ["Spice Route Restaurants", "Hospitality"],
  ["Om Sai Hardware", "Wholesale"],
  ["Pragati Agro Equipment", "Agriculture"],
  ["Aqua Pure Water Systems", "Manufacturing"],
  ["Heritage Homestays", "Hospitality"],
  ["Sanjeevani Clinics", "Healthcare"],
  ["Urban Kart Retail", "Retail"],
  ["Megha Constructions", "Construction"],
  ["Yash Motors", "Automotive"],
  ["Gulmohar Florists", "Retail"],
  ["Matrix Data Labs", "IT services"],
  ["Royal Tent House", "Events"],
  ["Pushpak Couriers", "Logistics"],
  ["Navratna Gems", "Retail"],
  ["Evergreen Nursery", "Agriculture"],
];
const SIZES = ["1–10 employees", "11–50 employees", "51–200 employees", "201–500 employees"];
const ALPHA = "ABCDEFGHJKLMNPQRSTUVWXYZ";
const gstin = (stateCode: string) =>
  `${stateCode}${Array.from({ length: 5 }, () => pick(ALPHA.split(""))).join("")}${int(1000, 9999)}${pick(ALPHA.split(""))}1Z${pick(ALPHA.split(""))}`;

export const companies: Company[] = COMPANY_NAMES.map(([name, industry], i) => {
  const [city, state, code] = pick(CITIES);
  return { id: `co${i + 1}`, name, industry, size: pick(SIZES), city, state, gstin: gstin(code) };
});
const companyDomain = (c: Company) =>
  c.name
    .toLowerCase()
    .replace(/&/g, "and")
    .replace(/[^a-z0-9]+/g, "")
    .slice(0, 18) + ".in";

// ── Contacts ────────────────────────────────────────────────────────────────────────────
const FIRST = [
  "Aditi", "Rahul", "Neha", "Arjun", "Kavya", "Siddharth", "Pooja", "Karan", "Meera", "Aditya",
  "Ishaan", "Riya", "Manish", "Divya", "Harsh", "Nisha", "Varun", "Shruti", "Amit", "Tanvi",
  "Kunal", "Anjali", "Rajesh", "Sunita", "Deepak", "Lakshmi", "Suresh", "Fatima", "Imran", "Gurpreet",
  "Harpreet", "Joseph", "Mary", "Nikhil", "Pallavi", "Sameer", "Swati", "Yogesh", "Zoya", "Abhishek",
  "Bhavna", "Chirag", "Esha", "Gaurav", "Hema", "Jatin", "Komal", "Mohit", "Naveen", "Ojasvi",
];
const LAST = [
  "Sharma", "Verma", "Patel", "Iyer", "Nair", "Reddy", "Gupta", "Joshi", "Kulkarni", "Deshpande",
  "Menon", "Rao", "Shah", "Mehta", "Singh", "Chauhan", "Banerjee", "Chatterjee", "Das", "Pillai",
  "Agarwal", "Bhat", "Kapoor", "Malhotra", "Saxena", "Trivedi", "Pandey", "Mishra", "Khan", "Fernandes",
  "D'Souza", "Gill", "Sandhu", "Naidu", "Hegde", "Shetty", "Jain", "Bose", "Mukherjee", "Thakur",
];
const DEVANAGARI_NAMES = ["राहुल वर्मा", "सुनीता देशमुख", "अमित त्रिपाठी", "प्रिया जोशी", "विजय पाटील", "गीता शर्मा"];
const TITLES = [
  "Founder", "Co-founder", "Managing director", "Director", "Proprietor", "Partner", "CEO",
  "Operations manager", "Purchase manager", "Finance manager", "Marketing head", "Store manager",
  "Admin manager", "General manager", "Head of sales", null,
];
const TAG_POOL = ["Hot", "VIP", "Repeat buyer", "Wholesale", "Festive offer", "Follow-up", "Bulk order", "GST registered"];

const STATUS_WEIGHTS: [ContactStatus, number][] = [
  ["New", 18],
  ["Contacted", 20],
  ["Qualified", 14],
  ["Proposal", 8],
  ["Customer", 28],
  ["Lost", 12],
];
const SOURCE_WEIGHTS: [LeadSource, number][] = [
  ["Meta ads", 24],
  ["Google ads", 16],
  ["Website", 18],
  ["WhatsApp", 16],
  ["Referral", 14],
  ["Walk-in", 6],
  ["Import", 6],
];

const AI_SUMMARIES = [
  "Interested in the annual plan for 3 branches. Asked for a GST invoice in the company name and a 10% festive discount. Prefers WhatsApp after 6 pm.",
  "Long-time customer with 4 paid invoices. Last order was delayed by a week; follow up on delivery feedback before pitching the upgrade.",
  "Came in through Meta ads in November. Comparing us with two local vendors. Decision maker is the managing director; budget around ₹3 L.",
  "Requested a demo for the inventory module. Payment terms of 30 days were agreed. Next step is to share the revised quotation.",
];

const CONTACT_COUNT = 1240;
export const contacts: Contact[] = [];
for (let i = 0; i < CONTACT_COUNT; i++) {
  const devanagari = i % 97 === 5;
  const first = pick(FIRST);
  const last = pick(LAST);
  const name = devanagari ? DEVANAGARI_NAMES[Math.floor(i / 97) % DEVANAGARI_NAMES.length] : `${first} ${last}`;
  const company = rand() < 0.88 ? pick(companies) : null;
  // Skew creation dates towards recent: 0–540 days ago
  const ageDays = Math.floor(Math.pow(rand(), 1.8) * 540);
  const createdAt = NOW - ageDays * DAY - int(2, 10) * HOUR;
  const status = i < 6 ? (["Qualified", "Customer", "Proposal", "New", "Contacted", "Customer"] as ContactStatus[])[i] : weighted(STATUS_WEIGHTS);
  const local = `${first}.${last}`.toLowerCase().replace(/[^a-z.]/g, "");
  const email = devanagari ? `contact${i}@gmail.com` : company && rand() < 0.75 ? `${local}@${companyDomain(company)}` : `${local}${int(1, 99)}@gmail.com`;
  const ownerId = pick(salesTeam).id;
  contacts.push({
    id: `c${i + 1}`,
    name,
    email,
    phone: rand() < 0.93 ? `${pick(["98", "97", "99", "90", "88", "70", "91", "81"])}${int(10000000, 99999999)}` : "",
    companyId: company?.id ?? null,
    jobTitle: company ? pick(TITLES) : null,
    city: company ? company.city : rand() < 0.7 ? pick(CITIES)[0] : null,
    leadSource: weighted(SOURCE_WEIGHTS),
    ownerId,
    followerIds: rand() < 0.4 ? [pick(salesTeam.filter((m) => m.id !== ownerId)).id] : [],
    status,
    tags: rand() < 0.45 ? Array.from(new Set([pick(TAG_POOL), ...(rand() < 0.3 ? [pick(TAG_POOL)] : [])])) : [],
    createdAt: iso(createdAt),
    lastActivityAt: null,
    aiSummary: i < 40 || rand() < 0.2 ? pick(AI_SUMMARIES) : null,
  });
}
// The very first contacts are the "featured" demo contacts with richer data.
contacts[0].name = "Kavya Nair";
contacts[0].email = "kavya.nair@nimbusinteriors.in";
contacts[0].companyId = "co4";
contacts[0].jobTitle = "Founder";
contacts[0].tags = ["Hot", "GST registered"];
contacts[0].ownerId = CURRENT_USER_ID;

// ── Activities ──────────────────────────────────────────────────────────────────────────
const ACTIVITY_TEMPLATES: Record<ActivityType, { title: string[]; body: (string | null)[] }> = {
  call: {
    title: ["Outgoing call · 6 min", "Incoming call · 12 min", "Missed call", "Outgoing call · 3 min"],
    body: ["Discussed pricing for 3 branches. Wants a revised quote by Friday.", "Asked about delivery timelines for Pune.", null, "Confirmed the demo slot for next week."],
  },
  email: {
    title: ["Sent quotation QT-2026-118", "Replied: Revised proposal", "Sent product brochure", "Opened your email"],
    body: ["Shared the revised quotation with 18% GST included.", "Thanks, we will review internally and revert by Monday.", "Attached the brochure and case studies.", null],
  },
  whatsapp: {
    title: ["WhatsApp message", "WhatsApp: shared catalogue", "WhatsApp reply"],
    body: ["Sir, please share the GST invoice in the company name.", "Shared the festive catalogue PDF.", "ठीक है, कल शाम तक पेमेंट कर देंगे।", "Can we get the delivery before Diwali?"],
  },
  sms: { title: ["SMS reminder sent"], body: ["Payment reminder for the pending invoice."] },
  note: {
    title: ["Note added"],
    body: [
      "Prefers calls after 6 pm. Decision maker is the managing director.",
      "Visited the showroom with family. Interested in the premium range.",
      "ग्राहक को अगले हफ्ते डेमो चाहिए।",
      "Budget approved for Q4. Send the contract once legal signs off.",
    ],
  },
  meeting: {
    title: ["Meeting: product demo", "Meeting: site visit", "Meeting: contract review"],
    body: ["Demo went well. Asked for references from similar businesses.", "Measured the space; quotation to follow.", "Reviewed payment terms; agreed on 30 days."],
  },
  payment: { title: ["Payment received"], body: ["Received via UPI against the latest invoice."] },
  stage: { title: ["Status changed to Qualified", "Status changed to Proposal", "Status changed to Contacted"], body: [null] },
};
const ACTIVITY_WEIGHTS: [ActivityType, number][] = [
  ["call", 26],
  ["email", 20],
  ["whatsapp", 24],
  ["note", 12],
  ["meeting", 8],
  ["sms", 3],
  ["payment", 4],
  ["stage", 3],
];

export const activities: Activity[] = [];
let activitySeq = 0;
contacts.forEach((c, idx) => {
  const created = Date.parse(c.createdAt);
  const count = idx < 6 ? int(26, 34) : rand() < 0.08 ? 0 : int(1, 9);
  // Recency: some contacts were touched minutes ago, most within weeks.
  let latest = idx === 0 ? NOW - 40 * MIN : idx < 12 ? NOW - int(5, 600) * MIN : NOW - Math.floor(Math.pow(rand(), 1.4) * Math.min(120, (NOW - created) / DAY)) * DAY - int(0, 600) * MIN;
  latest = Math.min(Math.max(latest, created + 30 * MIN), NOW - 5 * MIN);
  let t = latest;
  for (let k = 0; k < count; k++) {
    const type = weighted(ACTIVITY_WEIGHTS);
    const tpl = ACTIVITY_TEMPLATES[type];
    activities.push({
      id: `a${++activitySeq}`,
      contactId: c.id,
      type,
      title: pick(tpl.title),
      body: pick(tpl.body),
      actorId: rand() < 0.7 ? c.ownerId : pick(team).id,
      at: iso(t),
    });
    t -= int(2, 60) * HOUR + int(0, 4) * DAY;
    if (t < created) break;
  }
  if (count > 0) c.lastActivityAt = iso(latest);
});

// ── Deals ───────────────────────────────────────────────────────────────────────────────
const DEAL_KINDS = [
  "Annual maintenance contract",
  "Website redesign",
  "Bulk uniform order",
  "Office fit-out",
  "Inventory software",
  "Festive gifting order",
  "Solar rooftop installation",
  "Staff training programme",
  "CCTV and security setup",
  "Packaging supply",
  "Digital marketing retainer",
  "POS and billing setup",
  "Showroom renovation",
  "Cold storage expansion",
  "ERP implementation",
];
const STAGE_PLAN: [DealStage, number][] = [
  ["new", 12],
  ["qualified", 11],
  ["proposal", 13],
  ["negotiation", 9],
  ["won", 16],
  ["lost", 9],
];
export const deals: Deal[] = [];
let dealSeq = 0;
const customerish = contacts.filter((c) => c.companyId && c.status !== "New");
for (const [stage, n] of STAGE_PLAN) {
  for (let k = 0; k < n; k++) {
    const contact = deals.length === 0 ? contacts[0] : pick(customerish);
    const company = companies.find((c) => c.id === contact.companyId) ?? null;
    const open = stage !== "won" && stage !== "lost";
    const closeOffset = open ? int(-10, 75) : -int(0, 80);
    const wonAt = stage === "won" ? iso(k < 9 ? istMonthStart(NOW) + int(0, Math.max(0, Math.floor((NOW - istMonthStart(NOW)) / HOUR) - 1)) * HOUR : NOW - int(12, 120) * DAY) : null;
    deals.push({
      id: `d${++dealSeq}`,
      name: deals.length === 0 ? "Website redesign" : `${pick(DEAL_KINDS)}${rand() < 0.3 ? ` · ${company?.city ?? "HQ"}` : ""}`,
      pipeline: "Sales",
      companyId: company?.id ?? null,
      contactId: contact.id,
      value: roundTo(int(35000, 650000), 500),
      stage,
      priority: weighted<Priority>([
        ["High", 3],
        ["Medium", 5],
        ["Low", 3],
      ]),
      closeDate: iso(wonAt ? Date.parse(wonAt) : workTime(closeOffset)),
      ownerId: deals.length === 0 ? CURRENT_USER_ID : contact.ownerId,
      order: k,
      createdAt: iso(NOW - int(5, 160) * DAY),
      wonAt,
      lostReason: stage === "lost" ? pick(["Price too high", "Chose a competitor", "No budget", "No response"]) : null,
      lostNote: null,
    });
  }
}
// A small second pipeline so the pipeline selector has something to switch to.
for (let k = 0; k < 6; k++) {
  const contact = pick(customerish);
  deals.push({
    id: `d${++dealSeq}`,
    name: pick(["Reseller agreement", "Co-marketing campaign", "Referral partnership", "Channel partner onboarding"]),
    pipeline: "Partnerships",
    companyId: contact.companyId,
    contactId: contact.id,
    value: roundTo(int(50000, 400000), 500),
    stage: (["new", "qualified", "proposal", "negotiation", "new", "proposal"] as DealStage[])[k],
    priority: pick(["High", "Medium", "Low"] as Priority[]),
    closeDate: iso(workTime(int(5, 90))),
    ownerId: contact.ownerId,
    order: k,
    createdAt: iso(NOW - int(5, 60) * DAY),
    wonAt: null,
    lostReason: null,
    lostNote: null,
  });
}

// ── Invoices and payments ───────────────────────────────────────────────────────────────
const ITEM_POOL: [string, string, number][] = [
  ["Annual software subscription", "998314", 18],
  ["Implementation and onboarding", "998313", 18],
  ["Interior design consultation", "998391", 18],
  ["Cotton fabric (per metre)", "5208", 5],
  ["Packaging boxes (per 100)", "4819", 12],
  ["Solar panel 540 W", "8541", 12],
  ["Installation charges", "995461", 18],
  ["Staff training workshop", "999293", 18],
  ["CCTV camera kit", "8525", 18],
  ["Printed brochures (per 500)", "4911", 12],
  ["Spice gift hamper", "0910", 5],
  ["Annual maintenance contract", "998719", 18],
];
const customers = contacts.filter((c) => c.status === "Customer");
export const invoices: Invoice[] = [];
export const payments: Payment[] = [];
let invSeq = 0;
let paySeq = 0;
const METHOD_WEIGHTS: [PaymentMethod, number][] = [
  ["UPI", 40],
  ["Bank transfer", 30],
  ["Card", 12],
  ["Cheque", 10],
  ["Cash", 8],
];
const reference = (m: PaymentMethod) =>
  m === "UPI"
    ? `UPI/${int(300000000000, 699999999999)}`
    : m === "Bank transfer"
      ? `NEFT/${pick(["HDFC", "ICIC", "SBIN", "UTIB", "KKBK"])}${int(10000000, 99999999)}`
      : m === "Card"
        ? `CARD **** ${int(1000, 9999)}`
        : m === "Cheque"
          ? `CHQ ${int(100000, 999999)}`
          : "";

for (let monthsAgo = 13; monthsAgo >= 0; monthsAgo--) {
  const monthStart = istMonthStart(NOW, -monthsAgo);
  const monthEnd = monthsAgo === 0 ? NOW : istMonthStart(NOW, -monthsAgo + 1) - 1;
  // Revenue grows through the year with a festive bump in Oct–Nov.
  const monthIndex = new Date(monthStart + 6 * HOUR).getUTCMonth();
  const seasonal = monthIndex === 9 || monthIndex === 10 ? 1.35 : monthIndex === 2 ? 1.15 : 1;
  const count = Math.round((16 + (13 - monthsAgo) * 0.9) * seasonal) + int(-2, 2);
  for (let k = 0; k < count; k++) {
    const contact = invSeq === 0 ? contacts[1] : pick(customers);
    const company = companies.find((c) => c.id === contact.companyId) ?? null;
    const issue = monthStart + Math.floor(rand() * Math.max(1, monthEnd - monthStart));
    const termsDays = pick([7, 15, 15, 30, 30, 45]);
    const due = issue + termsDays * DAY;
    const items: LineItem[] = Array.from({ length: int(1, 3) }, () => {
      const [description, hsn, gstRate] = pick(ITEM_POOL);
      const quantity = description.includes("per") ? int(2, 40) : int(1, 4);
      const rate = description.includes("per") ? roundTo(int(400, 4800), 50) : roundTo(int(9000, 90000), 500) + pick([0, 0, 0.5]);
      return { description, hsn, quantity, rate, gstRate };
    });
    const intraState = (company?.state ?? TENANT_STATE) === TENANT_STATE;
    const draft: Invoice = {
      id: `inv${++invSeq}`,
      number: `INV-${new Date(issue + 5.5 * HOUR).getUTCFullYear()}-${String(invSeq + 1040).padStart(4, "0")}`,
      contactId: contact.id,
      companyId: company?.id ?? null,
      issueDate: iso(issue),
      dueDate: iso(due),
      items,
      intraState,
      status: "Sent",
      paid: 0,
      sentAt: iso(issue + 2 * HOUR),
    };
    const { total } = invoiceTotals(draft);
    const pastDue = due < NOW;
    let status: InvoiceStatus;
    const r = rand();
    if (monthsAgo === 0 && r < 0.12) status = "Draft";
    else if (r < 0.03) status = "Cancelled";
    else if (pastDue) status = monthsAgo >= 3 ? (r < 0.975 ? "Paid" : r < 0.99 ? "Overdue" : "Partially paid") : r < 0.74 ? "Paid" : r < 0.9 ? "Overdue" : "Partially paid";
    else status = r < 0.42 ? "Paid" : r < 0.55 ? "Partially paid" : "Sent";
    draft.status = status;
    if (status === "Draft") draft.sentAt = null;

    const payOn = (amount: number, at: number) => {
      const method = weighted(METHOD_WEIGHTS);
      payments.push({
        id: `p${++paySeq}`,
        invoiceId: draft.id,
        contactId: contact.id,
        date: iso(Math.min(at, NOW - 10 * MIN)),
        method,
        reference: reference(method),
        amount,
      });
    };
    // Payments always happen between issue and now (never in the future).
    const latestPay = Math.min(NOW - 30 * MIN, due + 10 * DAY);
    const payWindow = Math.max(HOUR, latestPay - issue);
    if (status === "Paid") {
      const payAt = issue + Math.floor(rand() * payWindow);
      if (rand() < 0.2) {
        const first = Math.round(total * 0.5 * 100) / 100;
        payOn(first, issue + Math.floor(rand() * payWindow * 0.5));
        payOn(Math.round((total - first) * 100) / 100, payAt);
      } else payOn(total, payAt);
      draft.paid = total;
    } else if (status === "Partially paid") {
      const part = Math.round(total * pick([0.25, 0.4, 0.5, 0.6]) * 100) / 100;
      payOn(part, issue + Math.floor(rand() * payWindow));
      draft.paid = part;
    }
    invoices.push(draft);
  }
}
// Number invoices in issue order so INV numbers increase with the issue date, per year.
{
  const perYear = new Map<number, number>();
  invoices
    .slice()
    .sort((a, b) => Date.parse(a.issueDate) - Date.parse(b.issueDate))
    .forEach((inv) => {
      const year = new Date(Date.parse(inv.issueDate) + 5.5 * HOUR).getUTCFullYear();
      const n = (perYear.get(year) ?? 0) + 1;
      perYear.set(year, n);
      inv.number = `INV-${year}-${String(n).padStart(4, "0")}`;
    });
}

// Overdue invoices that are past due but labelled "Partially paid" stay partially paid;
// make sure partially-paid past-due invoices are flagged so the "overdue" total is right.
export function isInvoiceOverdue(inv: Invoice, now = NOW) {
  if (inv.status === "Overdue") return true;
  return inv.status === "Partially paid" && Date.parse(inv.dueDate) < now;
}

/** Monthly expenses (₹), last 14 months, oldest first. */
export const monthlyExpenses: { month: string; amount: number }[] = Array.from({ length: 14 }, (_, i) => {
  const monthsAgo = 13 - i;
  const start = istMonthStart(NOW, -monthsAgo);
  return { month: iso(start), amount: roundTo(int(780000, 1180000) * (monthsAgo === 0 ? 0.62 : 1), 1000) };
});

// ── Tasks ───────────────────────────────────────────────────────────────────────────────
const TASK_TITLES = [
  "Call back about the revised quotation",
  "Send GST invoice for the November order",
  "Follow up on overdue payment",
  "Prepare demo for the inventory module",
  "Share festive catalogue on WhatsApp",
  "Confirm site visit timing",
  "Collect signed contract",
  "Review proposal with Priya",
  "Update delivery address",
  "Schedule onboarding call",
  "Send thank-you note after the meeting",
  "Check cheque clearance status",
];
export const tasks: Task[] = TASK_TITLES.map((title, i) => ({
  id: `t${i + 1}`,
  title,
  dueAt: iso(workTime([-2, -1, 0, 0, 0, 1, 1, 2, 3, 5, 8, 12][i])),
  contactId: contacts[i * 3 + 1].id,
  assigneeId: i % 4 === 3 ? "u2" : CURRENT_USER_ID,
  done: false,
}));

// ── Documents and tickets ───────────────────────────────────────────────────────────────
export const documents: DocumentFile[] = [];
export const tickets: Ticket[] = [];
const DOC_NAMES = ["Quotation QT-2026-118.pdf", "Signed contract.pdf", "Site photos.zip", "GST certificate.pdf", "Purchase order PO-4471.pdf", "Floor plan.dwg", "Brand guidelines.pdf", "Price list 2026.xlsx"];
const TICKET_SUBJECTS = ["Invoice shows wrong GSTIN", "Delivery delayed for order #4471", "Need a duplicate invoice copy", "Login issue on the customer portal", "Request to change billing address", "Payment deducted twice via UPI"];
contacts.slice(0, 300).forEach((c, idx) => {
  const docs = idx < 6 ? 5 : rand() < 0.35 ? int(1, 3) : 0;
  for (let k = 0; k < docs; k++) {
    documents.push({
      id: `doc${documents.length + 1}`,
      contactId: c.id,
      name: DOC_NAMES[(idx + k) % DOC_NAMES.length],
      size: int(80, 9000) * 1024,
      uploadedById: rand() < 0.6 ? c.ownerId : pick(team).id,
      at: iso(NOW - int(1, 90) * DAY - int(0, 600) * MIN),
    });
  }
  const tix = idx < 6 ? 3 : rand() < 0.12 ? 1 : 0;
  for (let k = 0; k < tix; k++) {
    tickets.push({
      id: `tk${tickets.length + 1}`,
      number: `TKT-${1200 + tickets.length}`,
      contactId: c.id,
      subject: pick(TICKET_SUBJECTS),
      priority: pick(["High", "Medium", "Low"] as Priority[]),
      status: pick(["Open", "Pending", "Resolved"] as const),
      updatedAt: iso(NOW - int(1, 400) * HOUR),
    });
  }
});

// ── Notifications ───────────────────────────────────────────────────────────────────────
const recentPaid = payments.slice(-1)[0];
export const notifications: AppNotification[] = [
  { id: "n1", kind: "payment", text: `Payment received from ${contacts.find((c) => c.id === recentPaid?.contactId)?.name ?? "a customer"}`, at: iso(NOW - 25 * MIN), read: false, href: "/finance" },
  { id: "n2", kind: "deal", text: "Priya Sharma moved “Office fit-out” to Negotiation", at: iso(NOW - 2 * HOUR), read: false, href: "/pipeline" },
  { id: "n3", kind: "mention", text: "Rohan Iyer mentioned you in a note on Kavya Nair", at: iso(NOW - 5 * HOUR), read: false, href: "/contacts/c1" },
  { id: "n4", kind: "invoice", text: "3 invoices became overdue today", at: iso(NOW - 26 * HOUR), read: true, href: "/finance?tab=overdue" },
  { id: "n5", kind: "task", text: "Task due today: Prepare demo for the inventory module", at: iso(NOW - 28 * HOUR), read: true, href: "/tasks" },
  { id: "n6", kind: "deal", text: "Sneha Kulkarni won “Packaging supply”", at: iso(NOW - 3 * DAY), read: true, href: "/pipeline" },
];
