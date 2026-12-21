from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Host readers at the removal boundary — existing implementation (015e40ba)',
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '19', 'ranksep': '0.50', 'pad': '0.2'},
    node_attr={
        'fontname': 'DejaVu Sans', 'fontsize': '13', 'shape': 'box',
        'fixedsize': 'false', 'labelloc': 'c', 'width': '0', 'height': '0', 'margin': '0.18,0.12',
    },
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '11'},
):
    with Cluster('Agent OS — authority to remove and resume'):
        directory = Node('SourceProtection::checkRoots\nSelect exact directories and apply project mount policy', nodeid='directory')
        record = Node('Recovery::cleanup\nAfter Docker and output checks, select each remaining file', nodeid='record')
    with Cluster('Shared PHP provider — native observation'):
        snapshots = Node('MountGuard::check\nRead configured Docker mounts before and after the host check', nodeid='snapshots')
        readers = Node('MountGuard::requireIdleHost / hostReaders\nObserve the exact target: idle, open or unknown\nOnly idle passes; a warning needs proven separation', nodeid='readers')
    legend = Node(
        'Dotted arrows = runtime calls; D and F are separate paths.\n'
        'Agent OS rechecks removal proof; a hold keeps the target and saved state.\n'
        'Snapshots do not lock out new readers or mounts.',
        nodeid='legend', shape='plaintext',
    )

    directory >> Edge(style='dotted', label='D1. Check the directory') >> snapshots
    snapshots >> Edge(style='dotted', label='D2. Check readers between snapshots') >> readers
    record >> Edge(style='dotted', label='F1. Check each exact file directly') >> readers
    readers >> Edge(style='invis') >> legend
