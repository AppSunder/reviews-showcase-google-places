#!/usr/bin/env python3
"""Draws the plugin's brand images from one set of shapes: a speech bubble with a star.

Needs Pillow and the Noto Sans fonts. Run from the repository root:  python3 scripts/make-brand.py

Writes
  .wordpress-org/   icon.svg, icon-128x128.png, icon-256x256.png, banner-772x250.png, banner-1544x500.png
                    (the folder wordpress.org keeps outside the plugin, in SVN /assets)
  assets/img/       menu_icon.svg (admin menu), gmblogo.svg (empty place photo), guest.png (empty avatar)
"""
import math
import os

from PIL import Image, ImageDraw, ImageFont

INDIGO_TOP, INDIGO_BOTTOM = (79, 70, 229), (49, 46, 129)   # #4f46e5 -> #312e81
GOLD = (251, 191, 36)                                          # #fbbf24
WHITE = (255, 255, 255)
SS = 4                                                         # drawing scale for smooth edges

FONT_DIR = '/usr/share/fonts/truetype/noto/'


def star_points(cx, cy, r_out, r_in_ratio=0.46, rotate=-90):
    pts = []
    for i in range(10):
        r = r_out if i % 2 == 0 else r_out * r_in_ratio
        a = math.radians(rotate + i * 36)
        pts.append((cx + r * math.cos(a), cy + r * math.sin(a)))
    return pts


# Shapes on a 256 grid: the bubble, its tail, and the star in it.
BUBBLE = dict(x0=40, y0=50, x1=216, y1=176, radius=34)
TAIL = [(82, 170), (82, 214), (128, 170)]
STAR = dict(cx=128, cy=112, r=48)


def gradient(size, top, bottom):
    img = Image.new('RGB', (size, size))
    d = ImageDraw.Draw(img)
    for y in range(size):
        t = y / max(size - 1, 1)
        d.line([(0, y), (size, y)], fill=tuple(round(top[i] + (bottom[i] - top[i]) * t) for i in range(3)))
    return img


def draw_mark(img, ox, oy, size):
    """The bubble and star, drawn onto img with its 256 grid scaled to size and placed at (ox, oy)."""
    k = size / 256.0
    d = ImageDraw.Draw(img)
    b = BUBBLE
    d.rounded_rectangle([ox + b['x0'] * k, oy + b['y0'] * k, ox + b['x1'] * k, oy + b['y1'] * k], radius=b['radius'] * k, fill=WHITE)
    d.polygon([(ox + x * k, oy + y * k) for x, y in TAIL], fill=WHITE)
    d.polygon([(ox + x * k, oy + y * k) for x, y in star_points(STAR['cx'], STAR['cy'], STAR['r'])], fill=GOLD)


def icon(size):
    big = size * SS
    img = gradient(big, INDIGO_TOP, INDIGO_BOTTOM)
    draw_mark(img, 0, 0, big)
    return img.resize((size, size), Image.LANCZOS)


def banner(w, h):
    big_w, big_h = w * SS, h * SS
    img = Image.new('RGB', (big_w, big_h))
    d = ImageDraw.Draw(img)
    for x in range(big_w):
        t = x / max(big_w - 1, 1)
        d.line([(x, 0), (x, big_h)], fill=tuple(round(INDIGO_BOTTOM[i] + (INDIGO_TOP[i] - INDIGO_BOTTOM[i]) * t) for i in range(3)))
    # A soft ring of light behind the mark.
    glow = Image.new('RGBA', (big_w, big_h), (0, 0, 0, 0))
    gd = ImageDraw.Draw(glow)
    s = big_h
    gd.ellipse([big_w * 0.04, -s * 0.15, big_w * 0.04 + s * 1.3, s * 1.15], fill=(255, 255, 255, 22))
    img = Image.alpha_composite(img.convert('RGBA'), glow).convert('RGB')

    mark = int(big_h * 0.62)
    mx, my = int(big_h * 0.18), (big_h - mark) // 2
    # The mark sits on its own rounded tile.
    tile = icon(mark // SS).resize((mark, mark), Image.LANCZOS)
    mask = Image.new('L', (mark, mark), 0)
    ImageDraw.Draw(mask).rounded_rectangle([0, 0, mark - 1, mark - 1], radius=int(mark * 0.22), fill=255)
    img.paste(tile, (mx, my), mask)

    d = ImageDraw.Draw(img)
    title_font = ImageFont.truetype(FONT_DIR + 'NotoSans-Bold.ttf', int(big_h * 0.15))
    sub_font = ImageFont.truetype(FONT_DIR + 'NotoSans-SemiBold.ttf', int(big_h * 0.15))
    tag_font = ImageFont.truetype(FONT_DIR + 'NotoSans-Regular.ttf', int(big_h * 0.072))
    tx = mx + mark + int(big_h * 0.12)
    ty = int(big_h * 0.20)
    d.text((tx, ty), 'AppSunder Reviews', font=title_font, fill=WHITE)
    d.text((tx, ty + int(big_h * 0.19)), 'for Google Places', font=sub_font, fill=(199, 210, 254))
    # Five stars, then the tagline.
    sy = ty + int(big_h * 0.43)
    for i in range(5):
        d.polygon(star_points(tx + big_h * 0.045 + i * big_h * 0.1, sy + big_h * 0.04, big_h * 0.04), fill=GOLD)
    d.text((tx, sy + int(big_h * 0.13)), 'Your Google reviews on your site. Free and open source.', font=tag_font, fill=(224, 231, 255))
    return img.resize((w, h), Image.LANCZOS)


def svg_number(n):
    return ('%.2f' % n).rstrip('0').rstrip('.')


def svg_star(cx, cy, r):
    return ' '.join('%s,%s' % (svg_number(x), svg_number(y)) for x, y in star_points(cx, cy, r))


def icon_svg():
    b = BUBBLE
    bubble = ('<rect x="%d" y="%d" width="%d" height="%d" rx="%d" fill="#fff"/>'
              % (b['x0'], b['y0'], b['x1'] - b['x0'], b['y1'] - b['y0'], b['radius']))
    tail = '<polygon points="%s" fill="#fff"/>' % ' '.join('%d,%d' % p for p in TAIL)
    star = '<polygon points="%s" fill="#fbbf24"/>' % svg_star(STAR['cx'], STAR['cy'], STAR['r'])
    return ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="256" height="256">'
            '<defs><linearGradient id="g" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4f46e5"/><stop offset="1" stop-color="#312e81"/></linearGradient></defs>'
            '<rect width="256" height="256" fill="url(#g)"/>%s%s%s</svg>\n' % (bubble, tail, star))


def menu_icon_svg():
    """One colour with the star cut out, so WordPress can paint it to match the admin colour scheme."""
    b = BUBBLE
    x0, y0, x1, y1, r = b['x0'], b['y0'], b['x1'], b['y1'], b['radius']
    # The bubble is a rounded rectangle path and the tail a triangle; the star is cut out with the even-odd rule.
    rect = ('M%d,%d H%d A%d,%d 0 0 1 %d,%d V%d A%d,%d 0 0 1 %d,%d H%d A%d,%d 0 0 1 %d,%d V%d A%d,%d 0 0 1 %d,%d Z'
            % (x0 + r, y0, x1 - r, r, r, x1, y0 + r, y1 - r, r, r, x1 - r, y1, x0 + r, r, r, x0, y1 - r, y0 + r, r, r, x0 + r, y0))
    # Both outlines run clockwise and the star counter-clockwise, so the star is a hole under the default fill rule
    # and the tail and bubble overlap without leaving a notch.
    tail = 'M%d,%d L%d,%d L%d,%d Z' % (TAIL[0][0], TAIL[0][1] - 4, TAIL[2][0], TAIL[2][1] - 4, TAIL[1][0], TAIL[1][1])
    star = 'M' + ' L'.join(reversed(svg_star(STAR['cx'], STAR['cy'], STAR['r']).split(' '))) + ' Z'
    return ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 256 256" width="20" height="20" fill="#a7aaad">'
            '<path d="%s %s %s"/></svg>\n' % (rect, tail, star))


def store_svg():
    """An empty place photo: a plain storefront, grey, so it never reads as a brand."""
    return ('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            '<path d="M3.2 4.4A1.4 1.4 0 0 1 4.5 3.5h15a1.4 1.4 0 0 1 1.3.9l1.1 4.2a2.6 2.6 0 0 1-1.1 2.7V19a1.5 1.5 0 0 1-1.5 1.5H4.8A1.5 1.5 0 0 1 3.3 19v-5.7A2.6 2.6 0 0 1 2.1 8.6z" fill="#9ca3af"/>'
            '<rect x="5.5" y="13" width="4.6" height="7.5" fill="#6b7280"/><rect x="12.3" y="13" width="6.2" height="4.4" rx=".5" fill="#e5e7eb"/>'
            '<path d="M3.2 8.6h17.6" stroke="#fff" stroke-width=".9" opacity=".7"/></svg>\n')


def guest_png():
    size = 128
    big = size * SS
    img = Image.new('RGB', (big, big), (229, 231, 235))
    d = ImageDraw.Draw(img)
    d.ellipse([big * 0.34, big * 0.2, big * 0.66, big * 0.52], fill=(156, 163, 175))
    d.ellipse([big * 0.16, big * 0.58, big * 0.84, big * 1.3], fill=(156, 163, 175))
    return img.resize((size, size), Image.LANCZOS)


def write(path, data):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    if hasattr(data, 'save'):
        data.save(path, optimize=True)
    else:
        with open(path, 'w', encoding='utf-8') as f:
            f.write(data)
    print(path)


if __name__ == '__main__':
    write('.wordpress-org/icon.svg', icon_svg())
    write('.wordpress-org/icon-128x128.png', icon(128))
    write('.wordpress-org/icon-256x256.png', icon(256))
    write('.wordpress-org/banner-772x250.png', banner(772, 250))
    write('.wordpress-org/banner-1544x500.png', banner(1544, 500))
    write('assets/img/menu_icon.svg', menu_icon_svg())
    write('assets/img/gmblogo.svg', store_svg())
    write('assets/img/guest.png', guest_png())
