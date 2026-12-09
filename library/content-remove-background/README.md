# Background Removal Tool

A PHP command for batch background removal using the rembg CLI.

## Features

- Remove backgrounds from single images or entire folders
- Support for multiple image formats (JPG, JPEG, PNG, BMP, WebP, TIFF)
- Automated batch processing
- Preserves transparency with PNG output
- Easy-to-use command-line interface

## Installation

1. Install the rembg CLI with its CPU runtime and make it available on `PATH`.
```bash
python3 -m pip install 'rembg[cpu,cli]'
```

2. The AI model will be downloaded automatically on first use (176MB)

## Usage

### Automated Script (Recommended)

From the Card directory, run the PHP script to process all images in the `images/` folder.

```bash
php remove_backgrounds.php
```

This will:
- Process all images in the `images/` directory
- Save results to `images-removed-background/` directory
- Add `_no_bg.png` suffix to output files
- Continue processing if an image fails and return exit code 1 if any image failed

### Manual CLI Usage

Process single image:
```bash
rembg i -m u2net input.jpg output.png
```

Process entire folder:
```bash
rembg p -m u2net input_folder output_folder
```

Other commands:
```bash
rembg --help          # Show help
rembg d               # Download all models
rembg s               # Start HTTP server
```

## Project Structure

```
remove-background/
├── images/                          # Input images
│   ├── 1839.jpg
│   ├── 20999.jpg
│   └── gros-plan-couple-delassant.jpg
├── images-removed-background/       # Output images (auto-created)
│   ├── 1839_no_bg.png
│   ├── 20999_no_bg.png
│   └── gros-plan-couple-delassant_no_bg.png
├── remove_backgrounds.php          # Automation script
└── README.md                      # This file
```

## How It Works

The PHP script selects the U²-Net model explicitly so the result does not depend on rembg's default model.

## Supported Image Formats

- Input: JPG, JPEG, PNG, BMP, WebP, TIFF
- Output: PNG (preserves transparency)

## Requirements

- PHP 8.0+ with CLI support and `proc_open`
- rembg CLI with the ONNX CPU runtime

## Notes

- First run will download the AI model (~176MB)
- Processing time depends on image size and complexity
- Output images are always saved as PNG to preserve transparency
