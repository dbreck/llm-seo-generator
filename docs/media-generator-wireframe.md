# Media Generator Page Wireframe

```
┌─────────────────────────────────────────────────────────────────────────────┐
│ 🎨 LLM SEO Generator > Media Generator                                      │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────────────┐
│ Active Provider: Ollama (Local) ✓                    [Go to Settings]       │
└─────────────────────────────────────────────────────────────────────────────┘

┌─────────────────────────────────────────────────────────────────────────────┐
│ [ Single Image ]  [ Bulk Process ]                                          │
└─────────────────────────────────────────────────────────────────────────────┘


┌── SINGLE IMAGE TESTING ─────────────────────────────────────────────────────┐
│                                                                              │
│ ┌─────────────────────┐    ┌─────────────────────────────────────────────┐ │
│ │                     │    │ Current Image Metadata                      │ │
│ │   [Image Preview]   │    │                                             │ │
│ │                     │    │ Filename: office-building-exterior.jpg      │ │
│ │    300 x 400 px     │    │ Alt Text: [Empty - needs generation]        │ │
│ │     JPG, 245KB      │    │ Caption: [Empty]                            │ │
│ │                     │    │ Description: [Empty]                        │ │
│ └─────────────────────┘    │                                             │ │
│                            └─────────────────────────────────────────────┘ │
│ [Select Different Image]                                                    │
│                                                                              │
│                                                                              │
│ ┌── Generation Settings ────────────────────────────────────────────────┐  │
│ │                                                                        │  │
│ │ Generate:  ☑ Alt Text  ☑ Caption  ☐ Description                       │  │
│ │                                                                        │  │
│ │ Custom Prompt (optional):                                              │  │
│ │ ┌────────────────────────────────────────────────────────────────┐   │  │
│ │ │ This is a commercial real estate building in downtown Chicago. │   │  │
│ │ │ Focus on professional, business-oriented descriptions.         │   │  │
│ │ └────────────────────────────────────────────────────────────────┘   │  │
│ │ ℹ️  Leave empty to use default prompt from Settings                    │  │
│ │                                                                        │  │
│ │                                     [Generate Metadata] 🔮             │  │
│ └────────────────────────────────────────────────────────────────────────┘  │
│                                                                              │
│                                                                              │
│ ┌── Generated Results ─────────────────────────────────────────────────┐   │
│ │                                                                       │   │
│ │ Status: ✓ Generated in 2.3s                                          │   │
│ │                                                                       │   │
│ │ Alt Text (68 characters):                                            │   │
│ │ ┌─────────────────────────────────────────────────────────────────┐ │   │
│ │ │ Modern glass office building in downtown Chicago business        │ │   │
│ │ │ district                                                         │ │   │
│ │ └─────────────────────────────────────────────────────────────────┘ │   │
│ │                                                                       │   │
│ │ Caption (112 characters):                                            │   │
│ │ ┌─────────────────────────────────────────────────────────────────┐ │   │
│ │ │ Contemporary commercial real estate property featuring floor-to- │ │   │
│ │ │ ceiling windows and modern architectural design in Chicago's     │ │   │
│ │ │ financial district                                               │ │   │
│ │ └─────────────────────────────────────────────────────────────────┘ │   │
│ │                                                                       │   │
│ │ [💾 Save to Image]  [🔄 Regenerate]  [✏️ Edit Before Saving]          │   │
│ └───────────────────────────────────────────────────────────────────────┘   │
│                                                                              │
└──────────────────────────────────────────────────────────────────────────────┘




┌── BULK PROCESSING TAB ──────────────────────────────────────────────────────┐
│                                                                              │
│ ┌── Filter Images ──────────────────────────────────────────────────────┐  │
│ │                                                                        │  │
│ │ Find images that need metadata:                                       │  │
│ │                                                                        │  │
│ │ Missing:  ☑ Alt Text  ☐ Caption  ☐ Description                        │  │
│ │                                                                        │  │
│ │ Date Range:  [Last 30 days ▼]  or  [Custom dates...]                 │  │
│ │                                                                        │  │
│ │ File Type:   ☑ Images Only  ☐ Include PDFs                            │  │
│ │                                                                        │  │
│ │                                            [Apply Filters]             │  │
│ └────────────────────────────────────────────────────────────────────────┘  │
│                                                                              │
│                                                                              │
│ ┌── Results ────────────────────────────────────────────────────────────┐  │
│ │                                                                        │  │
│ │ Found: 847 images matching filters                                    │  │
│ │                                                                        │  │
│ │ ⚠️  Large batch detected - will process in chunks of 50                │  │
│ │                                                                        │  │
│ └────────────────────────────────────────────────────────────────────────┘  │
│                                                                              │
│                                                                              │
│ ┌── Batch Settings ─────────────────────────────────────────────────────┐  │
│ │                                                                        │  │
│ │ Generate:  ☑ Alt Text  ☐ Caption  ☐ Description                       │  │
│ │                                                                        │  │
│ │ Custom Prompt (optional):                                              │  │
│ │ ┌────────────────────────────────────────────────────────────────┐   │  │
│ │ │                                                                │   │  │
│ │ └────────────────────────────────────────────────────────────────┘   │  │
│ │                                                                        │  │
│ │ Processing Speed:                                                      │  │
│ │ ○ Slow (3s delay)  ● Normal (1s delay)  ○ Fast (no delay)             │  │
│ │ ℹ️  Slower speeds reduce server load and API rate limit issues         │  │
│ │                                                                        │  │
│ │                                     [▶️  Start Batch Process]           │  │
│ └────────────────────────────────────────────────────────────────────────┘  │
│                                                                              │
│                                                                              │
│ ┌── Processing Status ──────────────────────────────────────────────────┐  │
│ │                                                                        │  │
│ │ Status: Processing... (can take several minutes)                      │  │
│ │                                                                        │  │
│ │ Progress: 127 / 847 completed (15%)                                   │  │
│ │ ████████░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░░           │  │
│ │                                                                        │  │
│ │ ✓ Successful: 124                                                     │  │
│ │ ⚠️  Skipped: 2 (non-image files)                                       │  │
│ │ ❌ Failed: 1                                                           │  │
│ │                                                                        │  │
│ │ Current: office-lobby-004.jpg (Alt Text)                              │  │
│ │                                                                        │  │
│ │                                        [⏸️ Pause]  [⏹️ Stop]            │  │
│ │                                                                        │  │
│ └────────────────────────────────────────────────────────────────────────┘  │
│                                                                              │
└──────────────────────────────────────────────────────────────────────────────┘


┌── RECENT ACTIVITY ──────────────────────────────────────────────────────────┐
│                                                                              │
│ Last 10 Generations:                                                        │
│                                                                              │
│ • office-exterior.jpg - Alt Text, Caption - 2 min ago ✓                     │
│ • conference-room.jpg - Alt Text - 5 min ago ✓                              │
│ • building-lobby.jpg - Alt Text, Caption, Description - 8 min ago ✓         │
│ • ...                                                                        │
│                                                                              │
│                                                    [View Full History]       │
│                                                                              │
└──────────────────────────────────────────────────────────────────────────────┘
```

---

# Updated Settings Page (Media Section)

```
┌─────────────────────────────────────────────────────────────────────────────┐
│ 🎨 LLM SEO Generator > Settings                                             │
└─────────────────────────────────────────────────────────────────────────────┘

... [Existing provider selection and configuration sections] ...

┌── MEDIA GENERATION SETTINGS ────────────────────────────────────────────────┐
│                                                                              │
│ Default Generation Options                                                  │
│                                                                              │
│ When generating metadata, include:                                          │
│ ☑ Alt Text                                                                  │
│ ☐ Caption                                                                   │
│ ☐ Description                                                               │
│                                                                              │
│                                                                              │
│ Auto-Generate on Upload                                                     │
│ ○ Off  ○ On (generate when new images are uploaded)                        │
│ ℹ️  May slow down uploads, especially with API providers                    │
│                                                                              │
│                                                                              │
│ Default Media Prompt                                                        │
│ ┌────────────────────────────────────────────────────────────────────────┐ │
│ │ Generate professional, SEO-friendly descriptions for images.           │ │
│ │ Focus on accuracy and clarity. Include relevant context about the      │ │
│ │ content, setting, and purpose of the image.                            │ │
│ └────────────────────────────────────────────────────────────────────────┘ │
│ This prompt is used for all media generation unless overridden.             │
│                                                                              │
│                                                                              │
│ Character Limits                                                            │
│ Alt Text max: [125] characters (recommended: 125)                           │
│ Caption max: [200] characters (recommended: 200)                            │
│ Description max: [500] characters (optional, leave empty for no limit)      │
│                                                                              │
└──────────────────────────────────────────────────────────────────────────────┘

... [Existing Site Context and Usage Statistics sections] ...

                                                              [Save Changes]
```