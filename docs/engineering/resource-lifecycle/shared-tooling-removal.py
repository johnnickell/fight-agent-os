from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

with Diagram(
    'Shared tooling at the removal boundary',
    filename=str(Path(__file__).with_suffix('')), outformat='png', show=False, direction='TB',
    graph_attr={'fontname': 'DejaVu Sans', 'fontsize': '20', 'ranksep': '0.55', 'pad': '0.2'},
    node_attr={
        'fontname': 'DejaVu Sans', 'fontsize': '13', 'shape': 'box',
        'fixedsize': 'false', 'labelloc': 'c', 'width': '0', 'height': '0', 'margin': '0.18,0.12',
    },
    edge_attr={'fontname': 'DejaVu Sans', 'fontsize': '11'},
):
    with Cluster('Agent OS — effect authority and recovery'):
        selection = Node('Teardown / WorktreeRemoval\nSelect the exact allocation and preserve recovery intent', nodeid='select')
        source = Node('WorktreeRemoval / SourceProtection\nCheck Git, publication or QA proof, and host readers', nodeid='source')
        final = Node('Agent OS invokes Worktrunk for source and ref\nVerify outcomes; check again before retiring saved state', nodeid='final')
    with Cluster('Shared PHP tooling API 1 — native checks and selected Docker effects'):
        docker = Node('DockerRetirement\nRemove admitted objects; check actual absence', nodeid='docker')
        mount = Node('MountGuard\nRead Docker inventory before and after host checks\nHold on overlap, uncertainty or changed evidence', nodeid='mount')
    legend = Node('Dotted arrow = ordered runtime interaction\nSnapshot checks do not lock out new consumers', nodeid='legend', shape='plaintext')

    selection >> Edge(style='dotted', label='1. Retire authorized Docker objects') >> docker
    docker >> Edge(style='dotted', label='2. If teardown permits, qualify source') >> source
    source >> Edge(style='dotted', label='3. Check last, after slower proof checks') >> mount
    mount >> Edge(style='dotted', label='4. Proceed only on a passing snapshot') >> final
    final >> Edge(style='invis') >> legend
