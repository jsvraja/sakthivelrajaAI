// Demo data used when SEM_MOCK_AI=1 (local UI work and tests, no API key needed).
// Sample business: a Chennai home-baking class. Not real data.
import { SeoFixes, Brief, GooglePlan, MetaPlan, Strategy, Rewrite } from "./schemas.js";

const h = (...xs) => xs;
const FIX = new Map([
  [SeoFixes, {
    summary: "The page loads fast and is secure, but Google has very little to work with: the title is vague, there is no meta description and no structured data. Fixing the top three items below should lift clicks within a few weeks.",
    priorityActions: [
      { title: "Write a keyword-led title", why: "The title is the headline people click on in Google.", how: "Replace the current title with option 1 below.", impact: "high", effort: "quick", code: "<title>Home Baking Classes in Chennai | Sweet Crumbs Studio</title>" },
      { title: "Add a meta description", why: "Without one Google picks random text, which lowers clicks.", how: "Paste this into the <head>.", impact: "high", effort: "quick", code: '<meta name="description" content="Learn eggless cakes, breads and cookies in small weekend batches in Anna Nagar. Beginner friendly, all ingredients included. Book a free trial class.">' },
      { title: "Add LocalBusiness schema", why: "Unlocks map and knowledge panel details.", how: "Paste the JSON-LD block on the right into the <head>.", impact: "medium", effort: "quick", code: "" },
      { title: "Add an FAQ section", why: "AI Overviews and ChatGPT quote clear Q&A.", how: "Add the FAQ below the pricing section with FAQPage schema.", impact: "medium", effort: "medium", code: "" },
    ],
    titleOptions: h("Home Baking Classes in Chennai | Sweet Crumbs Studio", "Eggless Baking Classes in Anna Nagar, Chennai | Book Now", "Learn Cake Baking in Chennai: Weekend Classes for Beginners"),
    descriptionOptions: h("Learn eggless cakes, breads and cookies in small weekend batches in Anna Nagar. Beginner friendly, all ingredients included. Book a free trial class.", "Hands-on baking classes in Chennai for beginners and home bakers. Small batches, certificate included, Tamil and English sessions. Reserve your seat today.", "Bake like a pro in 4 weekends. Eggless cake, cookie and bread courses in Anna Nagar with all ingredients provided. Call or WhatsApp to book a seat."),
    h1Suggestion: "Baking Classes in Chennai for Complete Beginners",
    jsonLd: '<script type="application/ld+json">\n{"@context":"https://schema.org","@type":"LocalBusiness","name":"Sweet Crumbs Studio","address":{"@type":"PostalAddress","addressLocality":"Chennai","addressRegion":"TN","addressCountry":"IN"}}\n</script>',
    keywordOpportunities: [
      { keyword: "baking classes in chennai", intent: "local", why: "Core service plus city, clear buying intent." },
      { keyword: "eggless cake baking course", intent: "commercial", why: "Matches your eggless speciality." },
      { keyword: "weekend baking class anna nagar", intent: "local", why: "Low competition, very relevant." },
    ],
    contentIdeas: [{ title: "Eggless sponge cake: 5 mistakes beginners make", targetKeyword: "eggless sponge cake recipe", format: "Blog + short video" }],
    faq: [{ q: "Do I need my own oven?", a: "No, every student gets an oven and all ingredients during class." }, { q: "Are classes in Tamil?", a: "Yes, we run Tamil and English batches every weekend." }],
  }],
  [Brief, {
    businessName: "Sweet Crumbs Studio", offering: "Weekend hands-on baking classes for beginners in Chennai", category: "Education / Cooking classes",
    usps: h("100% eggless recipes", "Small batches of 8", "All ingredients included", "Tamil and English batches"),
    targetAudience: "Women 22-45 in Chennai who want to bake at home or start a home bakery", locations: h("Chennai"), tone: "Warm and encouraging",
    primaryGoal: "leads", competitors: h("Local baking academies", "YouTube tutorials"), priceSignals: "Rs 4,500 per course",
    seedKeywords: h("baking classes chennai", "cake making course", "eggless baking class", "home baker course"),
  }],
  [GooglePlan, {
    campaignName: "Search | Baking Classes | Chennai", bidStrategy: "Maximize clicks for 2 weeks, then Maximize conversions",
    adGroups: [
      { name: "Baking classes - Chennai", theme: "Generic local intent", keywords: [
        { text: "baking classes in chennai", match: "phrase", intent: "local", priority: "high", estCpcBand: "medium" },
        { text: "baking course chennai", match: "exact", intent: "transactional", priority: "high", estCpcBand: "medium" },
        { text: "cake making class near me", match: "phrase", intent: "local", priority: "medium", estCpcBand: "low" }],
        negatives: h("free", "online"),
        headlines: h("Baking Classes in Chennai", "Eggless Baking Course", "Book a Free Trial Class", "Small Batches of 8 Only", "All Ingredients Included", "Sweet Crumbs Studio", "Learn to Bake in 4 Weekends", "Tamil & English Batches", "Start Your Home Bakery", "Anna Nagar Baking Studio", "Certificate on Completion", "Beginner Friendly Classes", "Enrol for This Weekend", "Bake Cakes Like a Pro", "This Headline Is Far Too Long For Google"),
        descriptions: h("Hands-on eggless baking classes in Anna Nagar. Small batches, all ingredients included.", "Learn cakes, cookies and breads in 4 weekends. Tamil and English batches. Book now.", "Start your home bakery with confidence. Certificate included. Free trial class.", "Ovens, tools and ingredients provided. Just bring your apron and enthusiasm."),
        path1: "baking", path2: "chennai" },
    ],
    campaignNegatives: h("jobs", "salary", "recipe pdf", "free download"),
    sitelinks: [{ text: "Course Fees", line1: "Rs 4,500 for 4 weekends", line2: "Ingredients included", path: "/fees" }, { text: "Book a Trial", line1: "Free 1-hour trial", line2: "Every Saturday", path: "/trial" }],
    callouts: h("100% Eggless", "Small Batches", "Certificate Included", "Free Trial Class"),
    snippet: { header: "Courses", values: h("Cakes", "Cookies", "Breads", "Cupcakes") },
    pmax: { headlines: h("Baking Classes Chennai", "Eggless Baking Course"), longHeadlines: h("Learn eggless baking in Chennai in 4 weekends with all ingredients included"), descriptions: h("Hands-on baking classes for beginners in Anna Nagar."), imageIdeas: h("Students frosting cakes in a bright kitchen"), audienceSignals: h("Interest: baking", "Custom segment: searched cake recipes") },
  }],
  [MetaPlan, {
    campaignName: "Leads | Baking Classes | Chennai", objective: "OUTCOME_LEADS", whyObjective: "You want enquiries, and Meta instant forms convert well on mobile.",
    adSets: [
      { name: "Broad Chennai 22-45 F", type: "broad", ageMin: 22, ageMax: 45, gender: "women", locations: h("Chennai"), interests: [], notes: "Let Advantage+ find people; creative does the targeting.", budgetShare: 50 },
      { name: "Baking interests", type: "interest", ageMin: 22, ageMax: 50, gender: "all", locations: h("Chennai"), interests: h("Baking", "Cake decorating", "Home bakery"), notes: "Stack related interests.", budgetShare: 30 },
      { name: "Website visitors 30d", type: "retargeting", ageMin: 18, ageMax: 65, gender: "all", locations: h("Chennai"), interests: [], notes: "Needs the Meta Pixel installed.", budgetShare: 20 },
    ],
    ads: [
      { name: "Pain - YouTube fails", angle: "Pain point", primaryText: "Tried YouTube recipes and the cake sank again? Learn the why behind every step in our small weekend batches.", headline: "Bake Your First Perfect Cake", description: "Free trial class", cta: "SIGN_UP", format: "reel", creativeBrief: "Sunken cake vs perfect sponge, then a smiling student. Text: 'Fix this in 1 class'." },
      { name: "Offer - free trial", angle: "Offer", primaryText: "Free 1-hour trial class this Saturday in Anna Nagar. Only 8 seats.", headline: "Free Baking Trial Class", description: "Only 8 seats", cta: "BOOK_TRAVEL", format: "single_image", creativeBrief: "Flat-lay of cupcakes with 'FREE TRIAL' badge." },
    ],
    placementsAdvice: "Use Advantage+ placements; Reels and Stories usually give cheaper leads.",
  }],
  [Strategy, {
    budgetSplit: [{ channel: "Google Search", percent: 60, why: "Catches people already searching for classes." }, { channel: "Meta (Facebook + Instagram)", percent: 40, why: "Creates demand among home bakers." }],
    estimates: { cpcLow: 8, cpcHigh: 25, convRateLowPct: 3, convRateHighPct: 8, assumptions: "Typical ranges for local education services in Indian metros. Estimates, not live data." },
    rollout: [{ period: "Week 1", focus: "Set up tracking", actions: h("Install GA4 and Meta Pixel", "Launch Search at 50% budget") }, { period: "Week 2", focus: "Launch Meta", actions: h("Start 2 ad sets", "Add negatives daily") }],
    landingPage: { messageMatchScore: 62, strengths: h("Clear photos of classes"), issues: [{ issue: "No price on the page", fix: "Show the course fee near the top.", impact: "high" }, { issue: "Booking needs 3 clicks", fix: "Add a WhatsApp button and a short form above the fold.", impact: "medium" }], headlineSuggestion: "Eggless Baking Classes in Chennai: Bake Your First Cake This Weekend", ctaSuggestion: "Book a free trial class" },
    tracking: { conversions: [{ name: "Form submit", how: "GA4 event on thank-you page, import into Google Ads" }, { name: "WhatsApp click", how: "GTM click trigger on wa.me links" }], utm: { google: "?utm_source=google&utm_medium=cpc&utm_campaign={campaignid}&utm_term={keyword}", meta: "?utm_source=meta&utm_medium=paid_social&utm_campaign={{campaign.name}}&utm_content={{ad.name}}" } },
    launchChecklist: h("Conversion tracking tested with a real form fill", "Location set to Chennai only", "Daily budget checked", "Ads reviewed for typos"),
    risks: h("Broad match without negatives will burn budget on 'free recipe' searches", "Judging Meta ads after 1 day"),
  }],
  [Rewrite, { variants: h("Bake Like a Pro in 4 Weeks", "Eggless Cakes Made Easy", "Your First Cake, Guaranteed", "Why Do Cakes Sink? Learn Here", "Free Trial Class This Week") }],
]);

export function mockFor(schema) {
  const v = FIX.get(schema);
  if (!v) throw new Error("No mock for schema");
  return structuredClone(v);
}
