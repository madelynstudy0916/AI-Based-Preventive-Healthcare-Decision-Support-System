"""Independent OCR HTTP endpoint; no persistence or prediction side effects."""

from flask import Blueprint, request
from oximeter_ocr import MAX_IMAGE_BYTES, UnreadableMonitorImage, read_oximeter_image

blueprint = Blueprint("oximeter", __name__)


@blueprint.post("/ocr/oximeter")
@blueprint.post("/ocr/pulse-oximeter")
def scan_oximeter():
    image = request.files.get("image")
    if image is None or not image.filename:
        return {
            "success": False,
            "message": "Choose a JPEG, PNG or WEBP oximeter photo.",
        }, 422
    content = image.read(MAX_IMAGE_BYTES + 1)
    if len(content) > MAX_IMAGE_BYTES:
        return {"success": False, "message": "The image must be 2 MB or smaller."}, 413
    try:
        readings = read_oximeter_image(content)
    except UnreadableMonitorImage:
        return {
            "success": False,
            "message": "Could not read the labelled display. Try a sharp, tightly cropped photo with both labels visible, or enter the values manually.",
        }, 422
    except Exception:
        return {
            "success": False,
            "message": "Image scanning is temporarily unavailable. Enter the values manually.",
        }, 503
    return {"success": True, **readings, "needs_review": True}
