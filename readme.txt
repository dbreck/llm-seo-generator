=== LLM SEO Generator ===
Contributors: dannybreckenridge
Tags: seo, metadata, ai, llm, image-alt-text, accessibility, ollama
Requires at least: 5.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-powered SEO metadata generation for images using local (Ollama) or API-based LLMs (Claude, OpenAI). Generate alt text, captions, and descriptions with vision support.

== Description ==

LLM SEO Generator automates the creation of SEO-optimized metadata for your media library using AI vision models. Works with local LLMs (Ollama - no API costs) or cloud providers (Claude, OpenAI).

**Key Features:**

* 🖼️ **Vision-Powered Analysis** - AI actually sees your images to generate accurate descriptions
* 🏠 **Local-First** - Run Ollama locally with no API costs or rate limits
* ⚡ **Bulk Processing** - Generate metadata for hundreds of images with progress tracking
* 🎯 **SEO Optimization** - Targeted keyword integration for better search rankings
* ♿ **Accessibility Focused** - WCAG-compliant alt text for screen readers
* 🎨 **Flexible Modes** - Fill gaps only or regenerate everything
* ⚙️ **Provider Choice** - Works with Ollama, Claude, or OpenAI
* 📦 **Manual Selection** - Pick specific images or use smart filters
* 🔘 **Quick Generation** - Button in attachment details for one-click metadata

**Perfect For:**

* Real estate sites with large property photo libraries
* E-commerce stores needing product image descriptions
* Photographers managing portfolio galleries
* Content creators with extensive media libraries
* Anyone who cares about accessibility and SEO

**How It Works:**

1. Connect your preferred LLM provider (Ollama recommended for unlimited free use)
2. Set default SEO keywords and context for your business
3. Generate metadata for single images or process hundreds in bulk
4. AI analyzes the actual image and generates natural, SEO-friendly descriptions

**What Gets Generated:**

* **Alt Text** - Brief, accessible descriptions (100-125 chars ideal)
* **Captions** - Engaging 1-2 sentence descriptions
* **Descriptions** - Comprehensive 2-3 sentence details

**Three Ways to Generate:**

1. **Single Image Testing** - Test and refine your prompts on individual images
2. **Bulk Processing** - Process hundreds of images with smart filtering and progress tracking
3. **Attachment Details** - Quick "Generate Metadata" button in media library modal

== Installation ==

1. Upload plugin files to `/wp-content/plugins/llm-seo-generator/`
2. Activate the plugin through 'Plugins' menu in WordPress
3. Go to LLM SEO Generator → Settings
4. Configure your LLM provider:
   * **Ollama (Recommended)**: Install Ollama locally, pull llava model, enter endpoint
   * **Claude**: Enter API key from Anthropic
   * **OpenAI**: Enter API key from OpenAI
5. Set default SEO keywords and custom prompt
6. Start generating metadata!

**Installing Ollama (Local, Free):**

1. Visit ollama.ai and download for your system
2. Run: `ollama pull llava` (vision model)
3. Keep Ollama running in background
4. Use endpoint: http://localhost:11434

**Recommended Models:**

* **Ollama**: llava (vision), llama3.2-vision (newer)
* **Claude**: claude-3-5-sonnet-20241022 (best quality)
* **OpenAI**: gpt-4o (vision support)

== Frequently Asked Questions ==

= Does this work with local LLMs? =

Yes! Ollama is the recommended provider - completely free, unlimited, and no data leaves your server. Perfect for privacy-conscious users and high-volume processing.

= Do I need an API key? =

Only if using Claude or OpenAI. Ollama runs locally with no API key required.

= Can it actually see my images? =

Yes! Vision models analyze the actual image content, not just filenames. The AI understands what's in the photo and generates contextually accurate descriptions.

= How long does bulk processing take? =

Approximately 10 images per minute with local Ollama (llava model). Cloud providers (Claude, OpenAI) are typically faster but have API costs and rate limits.

= Will it overwrite my existing metadata? =

Only if you choose "Regenerate all" mode. Default is "Only add missing" which preserves existing data and only fills in gaps.

= What if I have thousands of images? =

Bulk processing handles any size library with:
* Batch processing (10 images at a time)
* Real-time progress tracking
* Pause/resume functionality
* Success/failure counters
* 1-second delay between batches to prevent timeouts

= Is the alt text WCAG compliant? =

Yes! Prompts are designed for accessibility-first, SEO-optimized descriptions. Alt text targets 100-125 characters for optimal screen reader experience while maintaining SEO value.

= Can I customize the prompts? =

Absolutely! Set default SEO keywords and custom prompts in Settings. These apply to all generations but can be overridden per-session in the Media Generator interface.

= What happens if generation fails? =

Failed images are tracked separately from successful ones. You can review the failure count and retry failed images individually or in bulk.

= Can I select specific images to process? =

Yes! Choose between:
* **Filter Images** - Use smart filters (missing alt text, caption, description)
* **Select Manually** - Pick specific images from media library
* **Processing Modes** - Add missing only or regenerate all

= Does it support multiple languages? =

The plugin interface uses WordPress translation functions. LLM responses depend on your prompt language and the model's capabilities.

== Screenshots ==

1. Settings page - Configure LLM providers (Ollama, Claude, OpenAI) with API keys and endpoints
2. Media Generator - Single image testing interface with live preview and field selection
3. Bulk processing - Real-time progress bar with success/failure counters and pause/resume controls
4. Processing mode selection - Choose "Only add missing" (safe) or "Regenerate all" (overwrite)
5. Manual image selection - Pick specific images from media library with thumbnail preview
6. Filter options - Find images by missing alt text, caption, or description
7. Generated results - Shows alt text, caption, and description with character counts
8. Attachment details button - Quick "Generate Metadata" button in media library modal

== Changelog ==

= 1.0.0 =
* Initial release
* Single image metadata generation with vision support
* Bulk processing with filtering and progress tracking
* Three provider support: Ollama, Claude, OpenAI
* SEO keywords and custom prompts
* Processing modes: add missing vs regenerate all
* Manual image selection from media library
* Filter-based image finding (missing alt/caption/description)
* Settings integration with defaults
* Alt text optimization (100-125 char target, no truncation)
* Real-time progress tracking with pause/resume
* Batch processing (10 images at a time with 1s delay)
* Success/failure counters and error handling
* Attachment details modal integration
* One-click generation from media library

== Upgrade Notice ==

= 1.0.0 =
Initial release of LLM SEO Generator. Install Ollama locally for unlimited free metadata generation, or use Claude/OpenAI APIs.

== Additional Information ==

**Privacy & Data:**

When using Ollama (local), no data leaves your server. When using Claude or OpenAI, images are sent to their APIs for analysis. Review their privacy policies if this is a concern.

**Performance Tips:**

* Use Ollama locally for maximum speed and no API costs
* Process during off-peak hours for large batches
* Start with small test batches to refine your prompts
* Set realistic SEO keywords that match your business
* Use "Only add missing" mode for safe, incremental processing

**Support:**

For issues, feature requests, or questions:
* GitHub: [Your repository URL]
* Email: [Your support email]

**Credits:**

Developed by Danny Breckenridge for efficient, AI-powered media management.
