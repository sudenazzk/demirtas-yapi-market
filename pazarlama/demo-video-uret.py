from PIL import Image, ImageDraw, ImageFont
import cv2
import os

out = os.path.join(os.path.dirname(__file__), "YapiRota-Demo-30sn.mp4")
W, H, FPS = 1280, 720, 24

def font(size, bold=False):
    candidates = [
        r"C:\Windows\Fonts\arialbd.ttf" if bold else r"C:\Windows\Fonts\arial.ttf",
        r"C:\Windows\Fonts\segoeui.ttf",
    ]
    for path in candidates:
        if os.path.exists(path):
            return ImageFont.truetype(path, size)
    return ImageFont.load_default()

slides = [
    ("Yapı marketinizin\ntek kontrol merkezi", "#17365d", "#F4A62A"),
    ("Sipariş kaybolmasın\nWhatsApp yerine kayıtlı akış", "#2872b8", "#FFFFFF"),
    ("İki depo.\nKısmi sevk. Otomatik stok.", "#102F50", "#F4A62A"),
    ("Patron tek ekrandan\nsatış, tahsilat ve nakit", "#17365d", "#FFFFFF"),
    ("İnternet kesilse de\noffline saha siparişi", "#2872b8", "#F4A62A"),
    ("YapıRota\n15 dakikalık demo", "#102F50", "#FFFFFF"),
]

writer = cv2.VideoWriter(out, cv2.VideoWriter_fourcc(*"mp4v"), FPS, (W, H))
for title, bg, accent in slides:
    image = Image.new("RGB", (W, H), bg)
    draw = ImageDraw.Draw(image)
    draw.rectangle((0, 0, W, 18), fill=accent)
    y = 190
    for line in title.split("\n"):
        box = draw.textbbox((0, 0), line, font=font(58, True))
        x = (W - (box[2] - box[0])) // 2
        draw.text((x, y), line, font=font(58, True), fill=accent)
        y += 82
    draw.text((90, 620), "YapıRota ERP", font=font(32, True), fill="#FFFFFF")
    frame = cv2.cvtColor(__import__("numpy").array(image), cv2.COLOR_RGB2BGR)
    for _ in range(FPS * 5):
        writer.write(frame)
writer.release()
print(out)
